<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Allocation;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Pharmacy;
use App\Models\Refund;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ReceivablesService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReceivablesTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private User $ops;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enablePayments();
        $this->finance = $this->staff('finance');
        $this->ops = $this->staff('orders');
    }

    private function dispatched(User $buyer, string $method, int $qty = 2, ?int $prepaid = null): Order
    {
        $order = $this->placeOrder($buyer, [$this->product(1000, 100)->id => $qty], $method);
        if ($prepaid !== null) {
            $p = app(PaymentService::class);
            $p->acceptTransfer($p->submitTransfer($order, $buyer, 'TRF-'.Str::random(6), null, null), $prepaid, 'BANK-'.Str::random(8), now()->toDateString(), $this->finance);
        }
        $o = app(OrderService::class);
        $o->confirm($order, $this->ops);
        $o->startPreparing($order, $this->ops);
        $o->dispatch($order, $this->ops);

        return $order->fresh();
    }

    /** outstanding − unapplied = invoiced − credited − paid + refunded, and every figure equals its source rows. */
    private function assertReconciles(?Pharmacy $pharmacy = null): array
    {
        $b = app(ReceivablesService::class)->balances($pharmacy);
        $this->assertSame($b['outstanding_minor'] - $b['unapplied_minor'], $b['invoiced_minor'] - $b['credited_minor'] - $b['paid_minor'] + $b['refunded_minor']);
        $scope = fn ($q) => $pharmacy ? $q->where('pharmacy_id', $pharmacy->id) : $q;
        $this->assertSame((int) $scope(Invoice::query())->sum('total_minor'), $b['invoiced_minor']);
        $this->assertSame((int) $scope(Payment::where('status', 'posted'))->sum('amount_minor'), $b['paid_minor']);
        $this->assertSame((int) $scope(CreditNote::query())->sum('amount_minor'), $b['credited_minor']);
        $this->assertSame((int) $scope(Refund::query())->sum('amount_minor'), $b['refunded_minor']);
        $this->assertSame($scope(Invoice::query())->get()->sum(fn (Invoice $i) => $i->outstandingMinor()), $b['outstanding_minor']);
        $this->assertSame($scope(Payment::query())->get()->sum(fn (Payment $p) => $p->unappliedMinor()) + $scope(CreditNote::query())->get()->sum(fn (CreditNote $c) => $c->unappliedMinor()), $b['unapplied_minor']);
        if ($pharmacy) {
            $lines = app(ReceivablesService::class)->statement($pharmacy);
            $this->assertSame($b['outstanding_minor'] - $b['unapplied_minor'], $lines->isEmpty() ? 0 : $lines->last()['balance_minor'], 'statement closing balance');
        }

        return $b;
    }

    public function test_advances_are_recorded_before_dispatch_and_auto_allocated_when_the_invoice_is_posted(): void
    {
        $buyer = $this->pharmacyUser();
        $order = $this->placeOrder($buyer, [$this->product(1000, 100)->id => 2], 'bank_transfer');
        $p = app(PaymentService::class);
        $p->acceptTransfer($p->submitTransfer($order, $buyer, 'T1', null, null), 3000, 'BANK-A1', now()->toDateString(), $this->finance);
        $p->acceptTransfer($p->submitTransfer($order, $buyer, 'T2', null, null), 2175, 'BANK-A2', now()->toDateString(), $this->finance);

        // Before dispatch: money is unapplied credit (an advance), nothing is invoiced.
        $before = $this->assertReconciles($buyer->pharmacy);
        $this->assertSame([0, 5175, 0, 5175], [$before['invoiced_minor'], $before['paid_minor'], $before['outstanding_minor'], $before['unapplied_minor']]);
        $this->assertSame(0, Allocation::count());

        $o = app(OrderService::class);
        $o->confirm($order, $this->ops);
        $o->startPreparing($order, $this->ops);
        $o->dispatch($order, $this->ops);
        $invoice = Invoice::sole();
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $invoice->number);
        $this->assertSame([5175, 2000, 2500, 675], [$invoice->total_minor, $invoice->subtotal_minor, $invoice->delivery_fee_minor, $invoice->tax_minor]);
        $this->assertSame([3000, 2175], Allocation::orderBy('id')->pluck('amount_minor')->all());
        $after = $this->assertReconciles($buyer->pharmacy);
        $this->assertSame([5175, 5175, 0, 0], [$after['invoiced_minor'], $after['paid_minor'], $after['outstanding_minor'], $after['unapplied_minor']]);
        // Issuing again returns the same invoice and allocates nothing twice.
        $this->assertSame($invoice->id, app(ReceivablesService::class)->issueInvoice($order, $this->ops)->id);
        $this->assertSame(2, Allocation::count());

        // The invoice is printable by its owner and shows snapshot lines.
        $this->actingAs($buyer)->get('/invoices/'.$invoice->id)->assertOk()->assertSee($invoice->number)->assertSee('51.75 XTS')->assertSee('Print / save as PDF');
        // Posted documents cannot be deleted while allocations reference them.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => Invoice::whereKey($invoice->id)->delete());
    }

    public function test_allocations_cannot_exceed_the_payment_or_the_invoice_or_cross_pharmacies(): void
    {
        $buyer = $this->pharmacyUser();
        $r = app(ReceivablesService::class);
        $codA = $this->dispatched($buyer, 'cod');            // invoice 51.75 outstanding
        $codB = $this->dispatched($buyer, 'cod');            // invoice 51.75 outstanding
        $overpaid = app(PaymentService::class)->recordCodCollection($codA, 7000, 'COD-OVER', now()->toDateString(), 'Driver', (string) Str::uuid(), $this->finance);
        [$invoiceA, $invoiceB] = [$codA->invoice, $codB->invoice];
        // 70.00 collected against a 51.75 invoice: 51.75 applied automatically, 18.25 stays unapplied.
        $this->assertSame([0, 1825], [$invoiceA->outstandingMinor(), $overpaid->unappliedMinor()]);

        foreach ([[$invoiceA, 100, 'invoice already settled'], [$invoiceB, 1826, 'more than the payment has left'], [$invoiceB, 0, 'zero']] as [$invoice, $amount, $why]) {
            try {
                $r->allocate($invoice, $overpaid, null, $amount, $this->finance);
                $this->fail("allocation accepted: {$why}");
            } catch (BusinessRuleException) {
                $this->assertSame(1, Allocation::count());
            }
        }
        $stranger = $this->dispatched($this->pharmacyUser(), 'cod');
        try {
            $r->allocate($stranger->invoice, $overpaid, null, 100, $this->finance);
            $this->fail('cross-pharmacy allocation accepted');
        } catch (BusinessRuleException) {
            $this->assertSame(1, Allocation::count());
        }
        // The explicit allocation through the screen works once and cannot be repeated beyond the balance.
        $this->actingAs($this->finance)->post("/staff/invoices/{$invoiceB->id}/allocations", ['source' => 'payment:'.$overpaid->id, 'amount' => '18.25'])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/staff/invoices/{$invoiceB->id}/allocations", ['source' => 'payment:'.$overpaid->id, 'amount' => '0.01'])->assertSessionHas('error');
        $this->assertSame([0, 3350], [$overpaid->fresh()->unappliedMinor(), $invoiceB->fresh()->outstandingMinor()]);
        $this->assertSame(2, AuditLog::where('action', 'allocation.created')->count());
        $this->assertReconciles($buyer->pharmacy);
        $this->assertReconciles();
    }

    public function test_returns_are_credited_partially_or_fully_and_cash_refunds_are_separate_events(): void
    {
        $buyer = $this->pharmacyUser();
        $r = app(ReceivablesService::class);
        // Paid in full by transfer, dispatched, then 1 of 2 units comes back.
        $order = $this->dispatched($buyer, 'bank_transfer', 2, 5175);
        $invoice = $order->invoice;
        $allocation = $order->allocations()->sole();
        $return = app(OrderService::class)->recordReturn($order, [['allocation_id' => $allocation->id, 'quantity' => 1, 'disposition' => 'restock']], 'unopened', $this->ops);

        // Order operators cannot issue credit; finance can, linked to the inspected return.
        $this->actingAs($this->ops)->post("/staff/invoices/{$invoice->id}/credit-notes", ['amount' => '11.50', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->finance)->post("/staff/invoices/{$invoice->id}/credit-notes", ['amount' => '11.50', 'reason' => 'Returned 1 unit incl. tax', 'order_return_id' => $return->id])->assertSessionHasNoErrors();
        $note = CreditNote::sole();
        $this->assertMatchesRegularExpression('/^CN-\d{4}-\d{6}$/', $note->number);
        // The invoice was already paid, so the whole credit is unapplied and refundable.
        $this->assertSame([1150, 1150, 0], [$note->amount_minor, $note->unappliedMinor(), $invoice->fresh()->outstandingMinor()]);
        $this->assertSame(1150, $return->fresh()->credit_minor);
        // One credit note per return; never more credit than the invoice.
        $this->actingAs($this->finance)->post("/staff/invoices/{$invoice->id}/credit-notes", ['amount' => '1.00', 'reason' => 'again', 'order_return_id' => $return->id])->assertSessionHas('error');
        $this->actingAs($this->finance)->post("/staff/invoices/{$invoice->id}/credit-notes", ['amount' => '40.26', 'reason' => 'too much'])->assertSessionHas('error');
        $this->assertSame(1, CreditNote::count());
        $b = $this->assertReconciles($buyer->pharmacy);
        $this->assertSame([5175, 1150, 5175, 0, 0, 1150], [$b['invoiced_minor'], $b['credited_minor'], $b['paid_minor'], $b['refunded_minor'], $b['outstanding_minor'], $b['unapplied_minor']]);

        // Cash refund of part of the credit: a separate, traceable row; cannot exceed the credit.
        $key = (string) Str::uuid();
        $refund = $r->refund(null, $note, 1000, 'cash', 'RFD-100', now()->toDateString(), $key, $this->finance, 'handed to pharmacist');
        $this->assertSame($refund->id, $r->refund(null, $note, 1000, 'cash', 'RFD-100', now()->toDateString(), $key, $this->finance)->id);
        try {
            $r->refund(null, $note, 151, 'cash', 'RFD-101', now()->toDateString(), (string) Str::uuid(), $this->finance);
            $this->fail('refunded more than the credit');
        } catch (BusinessRuleException) {
            $this->assertSame(1, Refund::count());
        }
        $this->assertSame([$note->id, 1000, 'cash', 'RFD-100', $this->finance->id], [$refund->credit_note_id, $refund->amount_minor, $refund->method, $refund->reference, $refund->recorded_by]);
        $b = $this->assertReconciles($buyer->pharmacy);
        $this->assertSame([1000, 150], [$b['refunded_minor'], $b['unapplied_minor']]);
        $this->assertSame(1, AuditLog::where('action', 'credit_note.issued')->count());
        $this->assertSame(1, AuditLog::where('action', 'refund.recorded')->count());

        // Unpaid COD invoice: a full credit simply clears what is owed — nothing to refund.
        $cod = $this->dispatched($buyer, 'cod');
        $full = $r->issueCreditNote($cod->invoice, 5175, 'Order returned in full', $this->finance);
        $this->assertSame([0, 0], [$cod->invoice->fresh()->outstandingMinor(), $full->unappliedMinor()]);
        $this->assertReconciles($buyer->pharmacy);

        // The statement lists every document, dated, with references; and the pharmacy sees the same figures.
        $lines = $r->statement($buyer->pharmacy);
        $this->assertSame(['invoice', 'invoice', 'payment', 'credit_note', 'credit_note', 'refund'], $lines->pluck('type')->sort()->values()->all() === ['credit_note', 'credit_note', 'invoice', 'invoice', 'payment', 'refund'] ? ['invoice', 'invoice', 'payment', 'credit_note', 'credit_note', 'refund'] : $lines->pluck('type')->all());
        $this->assertContains($note->number, $lines->pluck('reference')->all());
        $this->assertContains('RFD-100', $lines->pluck('reference')->all());
        $page = $this->actingAs($buyer)->get('/statement')->assertOk();
        $page->assertSee($invoice->number)->assertSee($note->number)->assertSee('RFD-100')->assertSee('1.50 XTS');
        $this->actingAs($this->finance)->get('/staff/receivables/'.$buyer->pharmacy_id)->assertOk()->assertSee($note->number)->assertSee('1.50 XTS');
    }

    public function test_statement_dashboard_and_exports_come_from_the_same_records(): void
    {
        $a = $this->pharmacyUser(name: 'Alpha Pharmacy');
        $b = $this->pharmacyUser(name: '=Beta+Formula Pharmacy');
        $this->dispatched($a, 'bank_transfer', 2, 5175);   // paid
        $unpaid = $this->dispatched($a, 'cod', 1);         // 10 + 25 + 5.25 = 40.25 outstanding
        $this->dispatched($b, 'cod', 3);                   // 30 + 25 + 8.25 = 63.25 outstanding
        app(PaymentService::class)->recordCodCollection($unpaid, 1000, 'COD-P1', now()->toDateString(), 'Driver', (string) Str::uuid(), $this->finance);

        $totals = $this->assertReconciles();
        $pa = $this->assertReconciles($a->pharmacy);
        $pb = $this->assertReconciles($b->pharmacy);
        foreach (['invoiced_minor', 'paid_minor', 'outstanding_minor', 'unapplied_minor'] as $k) {
            $this->assertSame($totals[$k], $pa[$k] + $pb[$k], $k);
        }
        $this->assertSame([15525, 6175, 9350, 0], [$totals['invoiced_minor'], $totals['paid_minor'], $totals['outstanding_minor'], $totals['unapplied_minor']]);

        // Dashboard and receivables list show those same totals.
        $this->actingAs($this->finance)->get('/staff')->assertSee('155.25 XTS')->assertSee('93.50 XTS');
        $this->actingAs($this->finance)->get('/staff/receivables')->assertSee('155.25 XTS')->assertSee('Alpha Pharmacy')->assertSee('30.25 XTS')->assertSee('63.25 XTS');
        $this->actingAs($this->finance)->get('/staff/receivables?only=owing')->assertSee('Alpha Pharmacy');

        $csv = function (array $query): array {
            $response = $this->actingAs($this->finance)->get('/staff/exports/download?'.http_build_query($query + ['format' => 'csv']))->assertOk();
            $rows = array_map('str_getcsv', array_filter(explode("\n", ltrim($response->streamedContent(), "\u{FEFF}"))));
            $head = array_shift($rows);

            return array_map(fn ($r) => array_combine($head, $r), $rows);
        };
        // Balances export = the same per-pharmacy figures; formula-like names are neutralised.
        $balances = collect($csv(['report' => 'balances']))->keyBy('pharmacy');
        $this->assertSame(['92.00', '61.75', '30.25'], [$balances['Alpha Pharmacy']['invoiced'], $balances['Alpha Pharmacy']['paid'], $balances['Alpha Pharmacy']['outstanding']]);
        $this->assertArrayHasKey("'=Beta+Formula Pharmacy", $balances->all());
        $this->assertSame('63.25', $balances["'=Beta+Formula Pharmacy"]['outstanding']);
        // Invoice export filtered by pharmacy and payment status.
        $unpaidRows = $csv(['report' => 'invoices', 'pharmacy_id' => $a->pharmacy_id, 'payment_status' => 'unpaid']);
        $this->assertCount(1, $unpaidRows);
        $this->assertSame(['40.25', '10.00', '30.25'], [$unpaidRows[0]['total'], $unpaidRows[0]['settled'], $unpaidRows[0]['outstanding']]);
        $this->assertCount(2, $csv(['report' => 'invoices', 'pharmacy_id' => $a->pharmacy_id]));
        $this->assertCount(1, $csv(['report' => 'invoices', 'payment_status' => 'paid']));
        // Period filter.
        $this->assertCount(0, $csv(['report' => 'invoices', 'from' => now()->addDay()->toDateString()]));
        $this->assertCount(3, $csv(['report' => 'invoices', 'from' => now()->toDateString(), 'to' => now()->toDateString()]));
        // Payments export sums to the paid figure; statement export ends on the statement balance.
        $this->assertSame($totals['paid_minor'], (int) round(collect($csv(['report' => 'payments']))->sum(fn ($r) => (float) $r['amount']) * 100));
        $statement = $csv(['report' => 'statement', 'pharmacy_id' => $a->pharmacy_id]);
        $this->assertSame('30.25', end($statement)['balance']);
        $this->assertSame(app(ReceivablesService::class)->statement($a->pharmacy)->count(), count($statement));
        // XLSX works too and every download is audited.
        $this->actingAs($this->finance)->get('/staff/exports/download?report=balances&format=xlsx')->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertGreaterThanOrEqual(9, AuditLog::where('action', 'export.downloaded')->count());
        $this->actingAs($this->finance)->get('/staff/exports/download?report=statement&format=csv')->assertSessionHasErrors('pharmacy_id');
    }

    public function test_rounding_reconciles_across_many_odd_priced_orders(): void
    {
        $buyer = $this->pharmacyUser();
        $sum = 0;
        foreach ([[333, 3], [1, 7], [1999, 1], [4567, 9], [5, 1]] as [$price, $qty]) {
            $order = $this->placeOrder($buyer, [$this->product($price, 100)->id => $qty], 'cod');
            $this->assertSame($order->subtotal_minor + $order->delivery_fee_minor + $order->tax_minor, $order->total_minor);
            $this->assertSame(intdiv(($order->subtotal_minor + 2500) * 1500 + 5000, 10000), $order->tax_minor);
            $this->assertSame((int) $order->items()->sum('line_total_minor'), $order->subtotal_minor);
            $o = app(OrderService::class);
            $o->confirm($order, $this->ops);
            $o->startPreparing($order, $this->ops);
            $o->dispatch($order, $this->ops);
            app(PaymentService::class)->recordCodCollection($order, $order->total_minor, 'COD-R'.$order->id, now()->toDateString(), 'D', (string) Str::uuid(), $this->finance);
            $sum += $order->total_minor;
        }
        $b = $this->assertReconciles($buyer->pharmacy);
        $this->assertSame([$sum, $sum, 0, 0], [$b['invoiced_minor'], $b['paid_minor'], $b['outstanding_minor'], $b['unapplied_minor']]);
        $this->assertSame(0, app(ReceivablesService::class)->statement($buyer->pharmacy)->last()['balance_minor']);
    }
}
