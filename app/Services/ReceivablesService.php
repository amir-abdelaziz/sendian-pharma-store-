<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Allocation;
use App\Models\CreditNote;
use App\Models\FinanceItem;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Pharmacy;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Invoices, credit notes, allocations and refunds. Posted documents are never
 * edited or deleted: corrections are new rows (credit notes, refunds,
 * reversals). Statements, dashboards and exports all read these same tables.
 */
class ReceivablesService
{
    /** Issue the sales invoice for an order (once) and apply any advances already received for it. */
    public function issueInvoice(Order $order, ?User $actor): Invoice
    {
        return DB::transaction(function () use ($order, $actor) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($existing = Invoice::where('order_id', $order->id)->first()) {
                return $existing;
            }
            $today = now(config('sendian.timezone'));
            $invoice = Invoice::create([
                'number' => 'INV-'.$today->format('Y').'-'.str_pad((string) DB::scalar("SELECT nextval('invoice_number_seq')"), 6, '0', STR_PAD_LEFT),
                'order_id' => $order->id,
                'pharmacy_id' => $order->pharmacy_id,
                'currency' => $order->currency,
                'subtotal_minor' => $order->subtotal_minor,
                'delivery_fee_minor' => $order->delivery_fee_minor,
                'adjustment_minor' => $order->adjustment_minor,
                'tax_minor' => $order->tax_minor,
                'total_minor' => $order->total_minor,
                'tax_rate_bp' => $order->tax_rate_bp,
                'seller_snapshot' => [
                    'name' => config('sendian.company_name'),
                    'country' => config('sendian.country'),
                    'tax_label' => $order->tax_label,
                    'tax_registration_number' => config('sendian.tax.registration_number'),
                ],
                'buyer_snapshot' => $order->shipping_snapshot,
                'lines' => $order->items()->orderBy('id')->get()->map(fn ($i) => [
                    'name' => $i->product_name, 'barcode' => $i->barcode, 'unit' => $i->unit,
                    'quantity' => $i->quantity, 'unit_price_minor' => $i->unit_price_minor, 'line_total_minor' => $i->line_total_minor,
                ])->all(),
                'issued_on' => $today->toDateString(),
                'issued_by' => $actor?->id,
            ]);
            // Verified pre-dispatch transfers were recorded as advances: apply them now, oldest first.
            $advances = Payment::where('order_id', $order->id)->where('status', 'posted')->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
            foreach ($advances as $payment) {
                $amount = min($payment->unappliedMinor(), $invoice->outstandingMinor());
                if ($amount > 0) {
                    $this->writeAllocation($invoice, $payment, null, $amount, $actor);
                }
            }

            return $invoice;
        });
    }

    /** Apply part of a payment or credit note to an invoice of the same pharmacy. */
    public function allocate(Invoice $invoice, ?Payment $payment, ?CreditNote $creditNote, int $amountMinor, ?User $actor): Allocation
    {
        return DB::transaction(function () use ($invoice, $payment, $creditNote, $amountMinor, $actor) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $source = $payment ? Payment::lockForUpdate()->findOrFail($payment->id) : CreditNote::lockForUpdate()->findOrFail($creditNote->id);
            if ($source->pharmacy_id !== $invoice->pharmacy_id) {
                throw new BusinessRuleException(__('The payment and the invoice belong to different pharmacies.'));
            }
            if ($amountMinor <= 0 || $amountMinor > $source->unappliedMinor()) {
                throw new BusinessRuleException(__('The amount exceeds the usable balance of this payment.'), 'over_allocation');
            }
            if ($amountMinor > $invoice->outstandingMinor()) {
                throw new BusinessRuleException(__('The amount exceeds the outstanding balance of this invoice.'), 'over_allocation');
            }

            return $this->writeAllocation($invoice, $payment ? $source : null, $creditNote ? $source : null, $amountMinor, $actor);
        });
    }

    private function writeAllocation(Invoice $invoice, ?Payment $payment, ?CreditNote $creditNote, int $amount, ?User $actor): Allocation
    {
        $allocation = Allocation::create([
            'invoice_id' => $invoice->id,
            'payment_id' => $payment?->id,
            'credit_note_id' => $creditNote?->id,
            'amount_minor' => $amount,
            'created_by' => $actor?->id,
        ]);
        Audit::log('allocation.created', $allocation, null, ['invoice' => $invoice->number, 'amount_minor' => $amount, 'payment_id' => $payment?->id, 'credit_note_id' => $creditNote?->id], null, $actor?->id);

        return $allocation;
    }

    /**
     * Credit a posted invoice (approved return / correction). The credit is
     * applied to whatever is still outstanding on that invoice; anything left
     * over is unapplied credit that finance can refund or apply elsewhere.
     */
    public function issueCreditNote(Invoice $invoice, int $amountMinor, string $reason, User $actor, ?OrderReturn $return = null): CreditNote
    {
        return DB::transaction(function () use ($invoice, $amountMinor, $reason, $actor, $return) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $credited = (int) CreditNote::where('invoice_id', $invoice->id)->sum('amount_minor');
            if ($amountMinor <= 0 || $amountMinor > $invoice->total_minor - $credited) {
                throw new BusinessRuleException(__('The credit exceeds the invoice amount that has not been credited yet.'), 'over_credit');
            }
            if ($return && CreditNote::where('order_return_id', $return->id)->exists()) {
                throw new BusinessRuleException(__('A credit note was already issued for this return.'), 'duplicate_credit');
            }
            $today = now(config('sendian.timezone'));
            $note = CreditNote::create([
                'number' => 'CN-'.$today->format('Y').'-'.str_pad((string) DB::scalar("SELECT nextval('credit_note_number_seq')"), 6, '0', STR_PAD_LEFT),
                'invoice_id' => $invoice->id,
                'pharmacy_id' => $invoice->pharmacy_id,
                'order_return_id' => $return?->id,
                'currency' => $invoice->currency,
                'amount_minor' => $amountMinor,
                'reason' => $reason,
                'issued_on' => $today->toDateString(),
                'issued_by' => $actor->id,
            ]);
            $return?->update(['credit_minor' => $amountMinor]);
            $apply = min($amountMinor, $invoice->outstandingMinor());
            if ($apply > 0) {
                $this->writeAllocation($invoice, null, $note, $apply, $actor);
            }
            Audit::log('credit_note.issued', $note, null, ['number' => $note->number, 'invoice' => $invoice->number, 'amount_minor' => $amountMinor], $reason, $actor->id);

            return $note;
        });
    }

    /** Pay money back out of an unapplied payment or credit. A separate, traceable event. */
    public function refund(?Payment $payment, ?CreditNote $creditNote, int $amountMinor, string $method, string $reference, CarbonInterface|string $date, string $idempotencyKey, User $actor, ?string $note = null): Refund
    {
        return DB::transaction(function () use ($payment, $creditNote, $amountMinor, $method, $reference, $date, $idempotencyKey, $actor, $note) {
            if ($existing = Refund::where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }
            $source = $payment ? Payment::lockForUpdate()->findOrFail($payment->id) : CreditNote::lockForUpdate()->findOrFail($creditNote->id);
            if ($amountMinor <= 0 || $amountMinor > $source->unappliedMinor()) {
                throw new BusinessRuleException(__('The refund exceeds the unapplied balance.'), 'over_refund');
            }
            $orderId = $payment ? $source->order_id : $source->invoice->order_id;
            $refund = Refund::create([
                'pharmacy_id' => $source->pharmacy_id,
                'order_id' => $orderId,
                'payment_id' => $payment ? $source->id : null,
                'credit_note_id' => $creditNote ? $source->id : null,
                'currency' => $source->currency,
                'amount_minor' => $amountMinor,
                'method' => $method,
                'reference' => $reference,
                'refunded_on' => is_string($date) ? $date : $date->toDateString(),
                'idempotency_key' => $idempotencyKey,
                'note' => $note,
                'recorded_by' => $actor->id,
            ]);
            Audit::log('refund.recorded', $refund, null, ['amount_minor' => $amountMinor, 'method' => $method, 'payment_id' => $refund->payment_id, 'credit_note_id' => $refund->credit_note_id], $note, $actor->id);
            if ($orderId) {
                app(PaymentService::class)->refreshOrderPayment(Order::lockForUpdate()->findOrFail($orderId));
            }

            return $refund;
        });
    }

    public function openFinanceItem(string $type, int $pharmacyId, ?Order $order, ?Payment $payment, ?int $submissionId, ?int $amountMinor): ?FinanceItem
    {
        try {
            return DB::transaction(fn () => FinanceItem::create([
                'type' => $type,
                'pharmacy_id' => $pharmacyId,
                'order_id' => $order?->id,
                'payment_id' => $payment?->id,
                'transfer_submission_id' => $submissionId,
                'amount_minor' => $amountMinor,
            ]));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'finance_items_one_open')) {
                return null; // already open: repeat-safe
            }
            throw $e;
        }
    }

    public function resolveFinanceItem(FinanceItem $item, string $resolution, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($item, $resolution, $note, $actor) {
            $item = FinanceItem::lockForUpdate()->findOrFail($item->id);
            if ($item->status !== 'open') {
                return;
            }
            $item->update(['status' => 'resolved', 'resolution' => $resolution, 'resolution_note' => $note, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
            Audit::log('finance_item.resolved', $item, null, ['resolution' => $resolution], $note, $actor->id);
        });
    }

    /**
     * Balance figures for one pharmacy (or all when null).
     * Identity: outstanding − unapplied = invoiced − credited − paid + refunded.
     *
     * @return array{invoiced_minor: int, credited_minor: int, paid_minor: int, refunded_minor: int, outstanding_minor: int, unapplied_minor: int}
     */
    public function balances(?Pharmacy $pharmacy = null, ?string $from = null, ?string $to = null): array
    {
        $scope = fn ($q) => $q->when($pharmacy, fn ($q) => $q->where('pharmacy_id', $pharmacy->id));
        $between = fn ($q, $col) => $q->when($from, fn ($q) => $q->whereDate($col, '>=', $from))->when($to, fn ($q) => $q->whereDate($col, '<=', $to));
        $invoiced = (int) $between($scope(Invoice::query()), 'issued_on')->sum('total_minor');
        $credited = (int) $between($scope(CreditNote::query()), 'issued_on')->sum('amount_minor');
        $paid = (int) $between($scope(Payment::where('status', 'posted')), 'received_on')->sum('amount_minor');
        $refunded = (int) $between($scope(Refund::query()), 'refunded_on')->sum('amount_minor');
        $allocations = Allocation::whereNull('reversed_at');
        $allocatedToInvoices = (int) (clone $allocations)->whereIn('invoice_id', $scope(Invoice::query())->select('id'))->sum('amount_minor');
        $allInvoiced = (int) $scope(Invoice::query())->sum('total_minor');
        $allPaid = (int) $scope(Payment::where('status', 'posted'))->sum('amount_minor');
        $allCredited = (int) $scope(CreditNote::query())->sum('amount_minor');
        $allRefunded = (int) $scope(Refund::query())->sum('amount_minor');

        return [
            'invoiced_minor' => $invoiced,
            'credited_minor' => $credited,
            'paid_minor' => $paid,
            'refunded_minor' => $refunded,
            // Position figures are always "as of now", independent of the period filter.
            'outstanding_minor' => $allInvoiced - $allocatedToInvoices,
            'unapplied_minor' => $allPaid + $allCredited - $allocatedToInvoices - $allRefunded,
        ];
    }

    /**
     * Dated account statement lines with a running balance (positive = pharmacy owes).
     *
     * @return Collection<int, array<array-key, mixed>> each line: date, type, reference, description, debit_minor, credit_minor, balance_minor, order_reference
     */
    public function statement(Pharmacy $pharmacy, ?string $from = null, ?string $to = null): Collection
    {
        $lines = collect();
        foreach (Invoice::where('pharmacy_id', $pharmacy->id)->with('order:id,reference')->get() as $i) {
            $lines->push(['date' => $i->issued_on->toDateString(), 'sort' => 1, 'id' => $i->id, 'type' => 'invoice', 'reference' => $i->number, 'description' => '', 'debit_minor' => $i->total_minor, 'credit_minor' => 0, 'order_reference' => $i->order?->reference]);
        }
        foreach (Payment::where('pharmacy_id', $pharmacy->id)->where('status', 'posted')->with('order:id,reference')->get() as $p) {
            $lines->push(['date' => $p->received_on->toDateString(), 'sort' => 2, 'id' => $p->id, 'type' => 'payment', 'reference' => $p->reference, 'description' => $p->method, 'debit_minor' => 0, 'credit_minor' => $p->amount_minor, 'order_reference' => $p->order?->reference]);
        }
        foreach (CreditNote::where('pharmacy_id', $pharmacy->id)->with('invoice.order:id,reference')->get() as $c) {
            $lines->push(['date' => $c->issued_on->toDateString(), 'sort' => 3, 'id' => $c->id, 'type' => 'credit_note', 'reference' => $c->number, 'description' => $c->reason, 'debit_minor' => 0, 'credit_minor' => $c->amount_minor, 'order_reference' => $c->invoice?->order?->reference]);
        }
        foreach (Refund::where('pharmacy_id', $pharmacy->id)->with('order:id,reference')->get() as $r) {
            $lines->push(['date' => $r->refunded_on->toDateString(), 'sort' => 4, 'id' => $r->id, 'type' => 'refund', 'reference' => $r->reference, 'description' => $r->method, 'debit_minor' => $r->amount_minor, 'credit_minor' => 0, 'order_reference' => $r->order?->reference]);
        }
        $balance = 0;
        /** @var list<array<string, mixed>> $statement */
        $statement = [];
        foreach ($lines->sortBy([['date', 'asc'], ['sort', 'asc'], ['id', 'asc']]) as $line) {
            $balance += $line['debit_minor'] - $line['credit_minor'];
            unset($line['sort'], $line['id']);
            // The running balance covers the whole history; the period filter only limits which lines are shown.
            if ((! $from || $line['date'] >= $from) && (! $to || $line['date'] <= $to)) {
                $statement[] = $line + ['balance_minor' => $balance];
            }
        }

        return collect($statement);
    }
}
