<?php

namespace Tests\Feature;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\CodCollection;
use App\Models\FinanceItem;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\TransferSubmission;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $finance;

    private User $ops;

    private function order(string $method, int $qty = 2): Order
    {
        $this->enablePayments();
        $this->buyer ??= $this->pharmacyUser();
        $this->finance ??= $this->staff('finance');
        $this->ops ??= $this->staff('orders');

        return $this->placeOrder($this->buyer, [$this->product(1000, 50)->id => $qty], $method); // 2 × 10.00 + 25.00 + 15% = 51.75
    }

    private function prepare(Order $order): void
    {
        app(OrderService::class)->confirm($order, $this->ops);
        app(OrderService::class)->startPreparing($order, $this->ops);
    }

    public function test_bank_transfer_receipt_review_partial_payments_settlement_and_dispatch_gate(): void
    {
        $order = $this->order('bank_transfer');
        $this->assertSame(5175, $order->total_minor);
        $this->prepare($order);

        // Unpaid: the dispatch button is disabled and the server refuses.
        $this->actingAs($this->ops)->get('/staff/orders/'.$order->id)->assertSee('data-testid="dispatch-blocked"', false);
        $this->actingAs($this->ops)->post("/staff/orders/{$order->id}/status", ['to' => 'dispatched'])->assertSessionHas('error');
        $this->assertSame(FulfillmentStatus::Preparing, $order->fresh()->fulfillment_status);

        // The pharmacy submits a reference with a private receipt.
        $this->actingAs($this->buyer)->post("/orders/{$order->id}/transfer", ['reference' => 'TRF-1001', 'amount' => '30.00', 'receipt' => $this->pdf('receipt.pdf')])->assertSessionHasNoErrors()->assertRedirect("/orders/{$order->id}");
        $first = TransferSubmission::sole();
        $this->assertSame(['submitted', 3000], [$first->status, $first->claimed_amount_minor]);
        Storage::disk('local')->assertExists($first->receipt_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(PaymentStatus::UnderReview, $order->fresh()->payment_status);
        $this->actingAs($this->buyer)->get("/receipts/{$first->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->finance)->get('/staff/transfers?status=submitted')->assertSee($order->reference)->assertSee('TRF-1001');

        // Finance records what actually arrived (less than claimed) → partial payment, recorded as an advance.
        $this->actingAs($this->finance)->post("/staff/transfers/{$first->id}", ['decision' => 'accept', 'amount' => '25.00', 'reference' => 'BANK-REF-A', 'received_on' => now()->toDateString(), 'message' => 'Received 25.00'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([2500, PaymentStatus::PartiallyPaid], [$order->paid_minor, $order->payment_status]);
        $payment = Payment::sole();
        $this->assertSame([2500, 'BANK-REF-A', 'bank_transfer', $this->finance->id, 0], [$payment->amount_minor, $payment->reference, $payment->method, $payment->recorded_by, $payment->allocations()->count()]);
        $this->assertSame(1, AuditLog::where('action', 'payment.transfer_accepted')->count());
        // Still not dispatchable.
        $this->actingAs($this->ops)->post("/staff/orders/{$order->id}/status", ['to' => 'dispatched'])->assertSessionHas('error');
        $this->actingAs($this->buyer)->get("/orders/{$order->id}")->assertSee('26.75 XTS')->assertSee('Partially paid');

        // A second transfer is rejected with an explanation the customer sees, then resubmitted correctly.
        $this->actingAs($this->buyer)->post("/orders/{$order->id}/transfer", ['reference' => 'TRF-WRONG'])->assertSessionHasNoErrors();
        $second = TransferSubmission::latest('id')->first();
        $this->actingAs($this->finance)->from('/x')->post("/staff/transfers/{$second->id}", ['decision' => 'reject'])->assertSessionHasErrors('message');
        $this->actingAs($this->finance)->post("/staff/transfers/{$second->id}", ['decision' => 'reject', 'message' => 'No such transfer on our statement'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $second->fresh()->status);
        $this->assertSame([2500, PaymentStatus::PartiallyPaid], [$order->fresh()->paid_minor, $order->fresh()->payment_status]);
        $this->actingAs($this->buyer)->get("/orders/{$order->id}")->assertSee('No such transfer on our statement')->assertSee('Not accepted')->assertSee('Send transfer details');
        $this->actingAs($this->buyer)->post("/orders/{$order->id}/transfer", ['reference' => 'TRF-1002', 'amount' => '26.75'])->assertSessionHasNoErrors();
        $third = TransferSubmission::latest('id')->first();
        $this->actingAs($this->finance)->post("/staff/transfers/{$third->id}", ['decision' => 'accept', 'amount' => '26.75', 'reference' => 'BANK-REF-B', 'received_on' => now()->toDateString()])->assertSessionHasNoErrors();

        // Fully settled by two verified transfers → dispatch allowed, advances applied to the invoice.
        $order->refresh();
        $this->assertSame([5175, PaymentStatus::Paid, 2], [$order->paid_minor, $order->payment_status, Payment::count()]);
        $this->actingAs($this->ops)->post("/staff/orders/{$order->id}/status", ['to' => 'dispatched'])->assertSessionHasNoErrors();
        $this->assertSame(FulfillmentStatus::Dispatched, $order->fresh()->fulfillment_status);
        $invoice = Invoice::sole();
        $this->assertSame([5175, 0], [$invoice->settledMinor(), $invoice->outstandingMinor()]);
        $this->assertSame([2500, 2675], $invoice->allocations()->orderBy('id')->pluck('amount_minor')->all());
        $this->actingAs($this->buyer)->get("/orders/{$order->id}")->assertSee('Payment confirmed')->assertSee('Invoice issued')->assertSee('Dispatched');
    }

    public function test_duplicate_approval_is_idempotent_and_a_bank_reference_posts_only_once(): void
    {
        $order = $this->order('bank_transfer');
        $payments = app(PaymentService::class);
        $submission = $payments->submitTransfer($order, $this->buyer, 'TRF-1', null, null);
        // The same reference cannot be queued twice for one order.
        try {
            $payments->submitTransfer($order, $this->buyer, 'trf-1', null, null);
            $this->fail('duplicate submission accepted');
        } catch (BusinessRuleException $e) {
            $this->assertSame('duplicate_submission', $e->reasonCode);
        }
        $form = ['decision' => 'accept', 'amount' => '51.75', 'reference' => 'BANK-UNIQUE-1', 'received_on' => now()->toDateString()];
        $this->actingAs($this->finance)->post("/staff/transfers/{$submission->id}", $form)->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/staff/transfers/{$submission->id}", $form)->assertSessionHasNoErrors(); // double click / second tab
        $again = $payments->acceptTransfer($submission, 5175, 'BANK-UNIQUE-1', now()->toDateString(), $this->finance);
        $this->assertSame(1, Payment::count());
        $this->assertSame(Payment::sole()->id, $again->id);
        $this->assertSame(5175, $order->fresh()->paid_minor);

        // Another order claims the same bank reference: refused, nothing is posted.
        $other = $this->placeOrder($this->buyer, [$this->product(1000, 50)->id => 2], 'bank_transfer');
        $dup = $payments->submitTransfer($other, $this->buyer, 'TRF-2', null, null);
        $this->actingAs($this->finance)->post("/staff/transfers/{$dup->id}", ['decision' => 'accept', 'amount' => '51.75', 'reference' => 'bank-unique-1', 'received_on' => now()->toDateString()])->assertSessionHas('error');
        $this->assertSame(['submitted', 0, 1], [$dup->fresh()->status, $other->fresh()->paid_minor, Payment::count()]);
        // Validation keeps the entered values next to the right field.
        $this->actingAs($this->finance)->from("/staff/transfers/{$dup->id}")->post("/staff/transfers/{$dup->id}", ['decision' => 'accept', 'amount' => 'abc', 'reference' => 'R', 'received_on' => now()->addDay()->toDateString()])->assertSessionHasErrors(['amount', 'received_on']);
    }

    public function test_receipt_uploads_are_validated_and_bank_details_stay_out_of_logs(): void
    {
        $order = $this->order('bank_transfer');
        Log::spy();
        file_put_contents($php = tempnam(sys_get_temp_dir(), 'x'), '<?php system($_GET[0]);');
        $this->actingAs($this->buyer)->from("/orders/{$order->id}")->post("/orders/{$order->id}/transfer", ['reference' => 'TRF-SECRET-9', 'receipt' => new UploadedFile($php, 'receipt.pdf', 'application/pdf', null, true)])->assertSessionHasErrors('receipt');
        $this->actingAs($this->buyer)->from("/orders/{$order->id}")->post("/orders/{$order->id}/transfer", ['reference' => 'TRF-SECRET-9', 'receipt' => $this->pdf('big.pdf', config('sendian.uploads.receipt_max_kb') + 10)])->assertSessionHasErrors('receipt');
        $this->actingAs($this->buyer)->from("/orders/{$order->id}")->post("/orders/{$order->id}/transfer", ['reference' => ''])->assertSessionHasErrors('reference');
        $this->assertSame(0, TransferSubmission::count());
        $this->actingAs($this->buyer)->post("/orders/{$order->id}/transfer", ['reference' => 'TRF-SECRET-9', 'receipt' => $this->png('receipt.png')])->assertSessionHasNoErrors();
        $stored = TransferSubmission::sole()->receipt_path;
        $this->assertMatchesRegularExpression('#^receipts/\d+/[0-9a-f-]{36}\.png$#', $stored);
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('error');
        // A COD order has no transfer form.
        $cod = $this->order('cod');
        $this->actingAs($this->buyer)->post("/orders/{$cod->id}/transfer", ['reference' => 'X'])->assertSessionHas('error');
    }

    public function test_paid_order_cancelled_before_dispatch_and_late_transfers_go_to_finance(): void
    {
        $order = $this->order('bank_transfer');
        $payments = app(PaymentService::class);
        $paid = $payments->submitTransfer($order, $this->buyer, 'TRF-1', null, null);
        $pending = $payments->submitTransfer($order, $this->buyer, 'TRF-EXTRA', 1000, null);
        $payments->acceptTransfer($paid, 5175, 'BANK-1', now()->toDateString(), $this->finance);

        // Customer can no longer cancel online; staff can, and stock comes back.
        $this->actingAs($this->buyer)->post("/orders/{$order->id}/cancel")->assertSessionHas('error');
        $this->actingAs($this->ops)->post("/staff/orders/{$order->id}/status", ['to' => 'cancelled', 'reason' => 'Out of delivery area'])->assertSessionHasNoErrors();
        $this->assertSame(FulfillmentStatus::Cancelled, $order->fresh()->fulfillment_status);
        $this->assertNull(Invoice::first());
        $items = FinanceItem::orderBy('id')->get();
        $this->assertSame(['advance_on_cancelled_order', 'late_transfer'], $items->pluck('type')->all());
        $this->assertSame([5175, 1000], $items->pluck('amount_minor')->all());
        $this->actingAs($this->finance)->get('/staff/finance-items?status=open')->assertSee($order->reference)->assertSee('51.75 XTS');
        $this->actingAs($this->finance)->get('/staff')->assertSee('Finance items to resolve');

        // Money arrives for the cancelled order afterwards: it is recorded and routed to finance, not lost.
        $payments->acceptTransfer($pending, 1000, 'BANK-LATE', now()->toDateString(), $this->finance);
        $this->assertSame(1, FinanceItem::where('type', 'late_transfer')->whereNotNull('payment_id')->count());
        $this->assertSame(6175, (int) Payment::sum('amount_minor'));

        // Finance refunds the advance (a separate traceable event) and resolves the item.
        $advance = Payment::where('reference', 'BANK-1')->sole();
        $key = (string) Str::uuid();
        $refund = ['source' => 'payment:'.$advance->id, 'amount' => '51.75', 'method' => 'bank_transfer', 'reference' => 'RFD-1', 'refunded_on' => now()->toDateString(), 'idempotency_key' => $key];
        $this->actingAs($this->finance)->post('/staff/refunds', $refund)->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post('/staff/refunds', $refund)->assertSessionHasNoErrors(); // retried
        $this->assertSame(1, Refund::count());
        $this->assertSame(0, $advance->fresh()->unappliedMinor());
        $this->actingAs($this->finance)->post('/staff/refunds', ['source' => 'payment:'.$advance->id, 'amount' => '0.01', 'method' => 'cash', 'reference' => 'RFD-2', 'refunded_on' => now()->toDateString(), 'idempotency_key' => (string) Str::uuid()])->assertSessionHas('error');
        $this->actingAs($this->finance)->post('/staff/finance-items/'.$items[0]->id, ['resolution' => 'refunded', 'note' => 'Refunded by transfer RFD-1'])->assertSessionHasNoErrors();
        $this->assertSame(['resolved', 'refunded', $this->finance->id], [$items[0]->fresh()->status, $items[0]->fresh()->resolution, $items[0]->fresh()->resolved_by]);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
    }

    public function test_cash_on_delivery_dispatches_unpaid_and_records_delivery_and_collection_independently(): void
    {
        $order = $this->order('cod');
        $this->prepare($order);
        // No payment yet — dispatch is allowed for COD.
        $this->actingAs($this->ops)->post("/staff/orders/{$order->id}/status", ['to' => 'dispatched'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([FulfillmentStatus::Dispatched, PaymentStatus::AwaitingPayment, 0], [$order->fulfillment_status, $order->payment_status, $order->paid_minor]);
        $invoice = Invoice::sole();
        $this->assertSame(5175, $invoice->outstandingMinor());

        // Delivery is recorded by operations; it does not mark the order paid.
        $this->actingAs($this->ops)->post("/staff/orders/{$order->id}/status", ['to' => 'delivered'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([FulfillmentStatus::Delivered, PaymentStatus::AwaitingPayment], [$order->fulfillment_status, $order->payment_status]);
        $this->assertNotNull($order->delivered_at);
        // The customer-facing balance is preserved until cash actually reaches finance.
        $this->actingAs($this->buyer)->get("/orders/{$order->id}")->assertSee('Delivered')->assertSee('Awaiting payment')->assertSee('51.75 XTS');
        $this->actingAs($this->buyer)->get('/statement')->assertSee('data-testid="balance-outstanding_minor"', false);
        $this->actingAs($this->finance)->get('/staff/cod')->assertSee($order->reference);

        // Partial collection, then the rest. Paid only when the full amount is recorded.
        $collect = fn (string $amount, string $ref, string $key) => $this->actingAs($this->finance)->post("/staff/cod/{$order->id}", ['amount' => $amount, 'reference' => $ref, 'collected_on' => now()->toDateString(), 'collected_by' => 'Driver Omar', 'idempotency_key' => $key, 'order_id' => $order->id]);
        $k1 = (string) Str::uuid();
        $collect('20.00', 'COD-1', $k1)->assertSessionHasNoErrors();
        $collect('20.00', 'COD-1', $k1)->assertSessionHasNoErrors(); // form re-sent
        $order->refresh();
        $this->assertSame([2000, PaymentStatus::PartiallyPaid, 1], [$order->paid_minor, $order->payment_status, Payment::count()]);
        $this->assertSame(3175, $invoice->fresh()->outstandingMinor());
        $collect('31.75', 'COD-2', (string) Str::uuid())->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([5175, PaymentStatus::Paid], [$order->paid_minor, $order->payment_status]);
        $this->assertSame(0, $invoice->fresh()->outstandingMinor());
        $collection = CodCollection::first();
        $payment = $collection->payment;
        $this->assertSame(['Driver Omar', 'cash', 'COD-1', $this->finance->id], [$collection->collected_by_name, $payment->method, $payment->reference, $payment->recorded_by]);
        $this->assertSame(now()->toDateString(), $payment->received_on->toDateString());
        $this->actingAs($this->finance)->get('/staff/cod')->assertDontSee($order->reference);
        $types = $order->events()->pluck('type')->all();
        $this->assertContains('delivered', $types);
        $this->assertSame(2, count(array_keys($types, 'cash_collected')));

        // Cash cannot be recorded before dispatch, or against a bank-transfer order.
        $early = $this->order('cod');
        $this->actingAs($this->finance)->post("/staff/cod/{$early->id}", ['amount' => '1.00', 'reference' => 'COD-9', 'collected_on' => now()->toDateString(), 'collected_by' => 'X', 'idempotency_key' => (string) Str::uuid()])->assertSessionHas('error');
        $this->assertSame(2, Payment::count());
    }

    public function test_a_wrongly_posted_payment_is_reversed_not_deleted(): void
    {
        $order = $this->order('cod');
        $this->prepare($order);
        app(OrderService::class)->dispatch($order, $this->ops);
        $payment = app(PaymentService::class)->recordCodCollection($order, 5175, 'COD-X', now()->toDateString(), 'Driver', (string) Str::uuid(), $this->finance);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->actingAs($this->finance)->post("/staff/payments/{$payment->id}/reverse", ['reason' => 'Entered against the wrong order'])->assertSessionHasNoErrors();
        $payment->refresh();
        $this->assertSame(['reversed', $this->finance->id], [$payment->status, $payment->reversed_by]);
        $this->assertSame(1, Payment::count(), 'the row is preserved');
        $this->assertSame(5175, Invoice::sole()->outstandingMinor());
        $this->assertSame([0, PaymentStatus::AwaitingPayment], [$order->fresh()->paid_minor, $order->fresh()->payment_status]);
        // The reference is free to be posted correctly afterwards.
        app(PaymentService::class)->recordCodCollection($order, 5175, 'COD-X', now()->toDateString(), 'Driver', (string) Str::uuid(), $this->finance);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }
}
