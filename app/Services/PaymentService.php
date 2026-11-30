<?php

namespace App\Services;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CodCollection;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\TransferSubmission;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(private ReceivablesService $receivables, private PrivateFiles $files) {}

    /** Pharmacy tells us about a bank transfer (reference + optional private receipt). */
    public function submitTransfer(Order $order, User $user, string $reference, ?int $claimedAmountMinor, ?UploadedFile $receipt): TransferSubmission
    {
        $stored = $receipt ? $this->files->store($receipt, "receipts/{$order->pharmacy_id}") : null;
        try {
            return DB::transaction(function () use ($order, $user, $reference, $claimedAmountMinor, $stored) {
                $order = Order::lockForUpdate()->findOrFail($order->id);
                if ($order->payment_method !== PaymentMethod::BankTransfer) {
                    throw new BusinessRuleException(__('This order is not paid by bank transfer.'));
                }
                if ($order->paid_minor - $order->refunded_minor >= $order->total_minor && ! $order->isCancelled()) {
                    throw new BusinessRuleException(__('This order is already fully paid.'));
                }
                if (TransferSubmission::where('order_id', $order->id)->where('status', 'submitted')->whereRaw('lower(reference) = ?', [mb_strtolower($reference)])->exists()) {
                    throw new BusinessRuleException(__('This transfer reference is already waiting for review.'), 'duplicate_submission');
                }
                $submission = TransferSubmission::create([
                    'order_id' => $order->id,
                    'pharmacy_id' => $order->pharmacy_id,
                    'submitted_by' => $user->id,
                    'reference' => $reference,
                    'claimed_amount_minor' => $claimedAmountMinor,
                    'receipt_path' => $stored['path'] ?? null,
                    'receipt_name' => $stored['original_name'] ?? null,
                    'receipt_mime' => $stored['mime'] ?? null,
                ]);
                OrderEvent::create(['order_id' => $order->id, 'type' => 'transfer_submitted', 'actor_id' => $user->id, 'customer_visible' => true]);
                $this->refreshOrderPayment($order);
                if ($order->isCancelled()) {
                    $this->receivables->openFinanceItem('late_transfer', $order->pharmacy_id, $order, null, $submission->id, $claimedAmountMinor);
                }
                StaffNotifier::notify('transfer.submitted', 'payments.manage', route('staff.transfers.show', $submission, false), ['reference' => $order->reference], null, $order);

                return $submission;
            });
        } catch (\Throwable $e) {
            if ($stored) {
                Storage::disk($this->files->disk())->delete($stored['path']);
            }
            throw $e;
        }
    }

    /**
     * Finance matched the submission against money actually received.
     * Idempotent: approving an already accepted submission returns its payment.
     */
    public function acceptTransfer(TransferSubmission $submission, int $actualAmountMinor, string $actualReference, string $receivedOn, User $actor, ?string $message = null): Payment
    {
        try {
            return DB::transaction(function () use ($submission, $actualAmountMinor, $actualReference, $receivedOn, $actor, $message) {
                $submission = TransferSubmission::lockForUpdate()->findOrFail($submission->id);
                if ($submission->status === 'accepted') {
                    return Payment::findOrFail($submission->payment_id);
                }
                if ($submission->status !== 'submitted') {
                    throw new BusinessRuleException(__('This submission was already reviewed.'));
                }
                if ($actualAmountMinor <= 0) {
                    throw new BusinessRuleException(__('Enter the amount actually received.'));
                }
                $order = Order::lockForUpdate()->findOrFail($submission->order_id);
                $payment = Payment::create([
                    'pharmacy_id' => $order->pharmacy_id,
                    'order_id' => $order->id,
                    'method' => 'bank_transfer',
                    'currency' => $order->currency,
                    'amount_minor' => $actualAmountMinor,
                    'reference' => trim($actualReference),
                    'received_on' => $receivedOn,
                    'idempotency_key' => (string) Str::uuid(),
                    'recorded_by' => $actor->id,
                ]);
                $submission->update(['status' => 'accepted', 'review_message' => $message, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'payment_id' => $payment->id]);
                $this->afterPaymentPosted($order, $payment, $actor);
                OrderEvent::create(['order_id' => $order->id, 'type' => 'payment_verified', 'actor_id' => $actor->id, 'customer_visible' => true, 'data' => ['amount_minor' => $actualAmountMinor]]);
                Audit::log('payment.transfer_accepted', $payment, null, ['order' => $order->reference, 'amount_minor' => $actualAmountMinor], null, $actor->id);

                return $payment;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'payments_unique_reference')) {
                throw new BusinessRuleException(__('A payment with this bank reference has already been posted.'), 'duplicate_payment');
            }
            throw $e;
        }
    }

    public function rejectTransfer(TransferSubmission $submission, string $message, User $actor): void
    {
        DB::transaction(function () use ($submission, $message, $actor) {
            $submission = TransferSubmission::lockForUpdate()->findOrFail($submission->id);
            if ($submission->status === 'rejected') {
                return;
            }
            if ($submission->status !== 'submitted') {
                throw new BusinessRuleException(__('This submission was already reviewed.'));
            }
            $order = Order::lockForUpdate()->findOrFail($submission->order_id);
            $submission->update(['status' => 'rejected', 'review_message' => $message, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            OrderEvent::create(['order_id' => $order->id, 'type' => 'transfer_rejected', 'actor_id' => $actor->id, 'customer_visible' => true, 'data' => ['message' => $message]]);
            $this->refreshOrderPayment($order);
            Audit::log('payment.transfer_rejected', $submission, null, ['order' => $order->reference], $message, $actor->id);
        });
    }

    /** Cash actually handed to the company for a COD order. Separate from the delivery event. */
    public function recordCodCollection(Order $order, int $amountMinor, string $reference, string $collectedOn, string $collectedByName, string $idempotencyKey, User $actor): Payment
    {
        try {
            return DB::transaction(function () use ($order, $amountMinor, $reference, $collectedOn, $collectedByName, $idempotencyKey, $actor) {
                if ($existing = Payment::where('idempotency_key', $idempotencyKey)->first()) {
                    return $existing;
                }
                $order = Order::lockForUpdate()->findOrFail($order->id);
                if ($order->payment_method !== PaymentMethod::Cod) {
                    throw new BusinessRuleException(__('This order is not cash on delivery.'));
                }
                if (! in_array($order->fulfillment_status, [FulfillmentStatus::Dispatched, FulfillmentStatus::Delivered], true)) {
                    throw new BusinessRuleException(__('Cash can only be collected for a dispatched order.'));
                }
                if ($amountMinor <= 0) {
                    throw new BusinessRuleException(__('Enter the amount collected.'));
                }
                $payment = Payment::create([
                    'pharmacy_id' => $order->pharmacy_id,
                    'order_id' => $order->id,
                    'method' => 'cash',
                    'currency' => $order->currency,
                    'amount_minor' => $amountMinor,
                    'reference' => trim($reference),
                    'received_on' => $collectedOn,
                    'idempotency_key' => $idempotencyKey,
                    'recorded_by' => $actor->id,
                ]);
                CodCollection::create(['order_id' => $order->id, 'payment_id' => $payment->id, 'collected_by_name' => $collectedByName]);
                $this->afterPaymentPosted($order, $payment, $actor);
                OrderEvent::create(['order_id' => $order->id, 'type' => 'cash_collected', 'actor_id' => $actor->id, 'customer_visible' => true, 'data' => ['amount_minor' => $amountMinor]]);
                Audit::log('payment.cod_collected', $payment, null, ['order' => $order->reference, 'amount_minor' => $amountMinor], null, $actor->id);

                return $payment;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'payments_unique_reference')) {
                throw new BusinessRuleException(__('A collection with this reference has already been posted.'), 'duplicate_payment');
            }
            throw $e;
        }
    }

    /** Undo a wrongly posted payment. The row stays; its allocations are reversed. */
    public function reversePayment(Payment $payment, string $reason, User $actor): void
    {
        DB::transaction(function () use ($payment, $reason, $actor) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'reversed') {
                return;
            }
            if ($payment->refunds()->exists()) {
                throw new BusinessRuleException(__('A payment that was partly refunded cannot be reversed.'));
            }
            $payment->allocations()->whereNull('reversed_at')->update(['reversed_at' => now()]);
            $payment->update(['status' => 'reversed', 'reversed_at' => now(), 'reversed_by' => $actor->id, 'reversal_reason' => $reason]);
            if ($payment->order_id) {
                $order = Order::lockForUpdate()->findOrFail($payment->order_id);
                OrderEvent::create(['order_id' => $order->id, 'type' => 'payment_reversed', 'actor_id' => $actor->id, 'customer_visible' => true, 'data' => ['amount_minor' => $payment->amount_minor]]);
                $this->refreshOrderPayment($order);
            }
            Audit::log('payment.reversed', $payment, ['status' => 'posted'], ['status' => 'reversed'], $reason, $actor->id);
        });
    }

    private function afterPaymentPosted(Order $order, Payment $payment, User $actor): void
    {
        $invoice = Invoice::where('order_id', $order->id)->lockForUpdate()->first();
        if ($invoice) {
            $amount = min($payment->amount_minor, $invoice->outstandingMinor());
            if ($amount > 0) {
                $this->receivables->allocate($invoice, $payment, null, $amount, $actor);
            }
        }
        if ($order->isCancelled()) {
            // Money arrived for an order that no longer exists commercially.
            $this->receivables->openFinanceItem('late_transfer', $order->pharmacy_id, $order, $payment, null, $payment->amount_minor);
        }
        $this->refreshOrderPayment($order);
    }

    /** Recompute the cached payment figures and status of an order from the ledger rows. */
    public function refreshOrderPayment(Order $order): void
    {
        $paid = (int) Payment::where('order_id', $order->id)->where('status', 'posted')->sum('amount_minor');
        $refunded = (int) Refund::where('order_id', $order->id)->sum('amount_minor');
        $pending = TransferSubmission::where('order_id', $order->id)->where('status', 'submitted')->exists();
        $status = match (true) {
            $refunded > 0 && $refunded >= $paid => PaymentStatus::Refunded,
            $refunded > 0 => PaymentStatus::PartiallyRefunded,
            $paid >= $order->total_minor => PaymentStatus::Paid,
            $paid > 0 => PaymentStatus::PartiallyPaid,
            $pending => PaymentStatus::UnderReview,
            default => PaymentStatus::AwaitingPayment,
        };
        $order->forceFill(['paid_minor' => $paid, 'refunded_minor' => $refunded, 'payment_status' => $status])->save();
    }
}
