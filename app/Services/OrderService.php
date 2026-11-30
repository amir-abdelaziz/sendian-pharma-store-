<?php

namespace App\Services;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Payment;
use App\Models\TransferSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Fulfilment state machine.
 *
 *   placed → confirmed → preparing → dispatched → delivered
 *   placed | confirmed | preparing → cancelled
 *
 * Who: staff with orders.manage perform every transition; the pharmacy may
 * cancel its own order only while it is "placed" and nothing has been paid.
 * Effects: dispatch consumes the reservation and issues the invoice;
 * cancellation releases the reservation exactly once; bank-transfer orders
 * cannot be dispatched until verified payments cover the total.
 */
class OrderService
{
    public function __construct(private InventoryService $inventory, private ReceivablesService $receivables) {}

    public function confirm(Order $order, User $actor): Order
    {
        return $this->transition($order, FulfillmentStatus::Confirmed, $actor, fn (Order $o) => $o->confirmed_at = now());
    }

    public function startPreparing(Order $order, User $actor): Order
    {
        return $this->transition($order, FulfillmentStatus::Preparing, $actor);
    }

    public function dispatch(Order $order, User $actor): Order
    {
        try {
            return DB::transaction(function () use ($order, $actor) {
                $order = Order::lockForUpdate()->findOrFail($order->id);
                if ($order->fulfillment_status === FulfillmentStatus::Dispatched) {
                    return $order; // repeat-safe
                }
                $this->assertTransition($order, FulfillmentStatus::Dispatched);
                if ($order->payment_method === PaymentMethod::BankTransfer && $order->paid_minor - $order->refunded_minor < $order->total_minor) {
                    throw new BusinessRuleException(__('This bank-transfer order cannot be dispatched until verified payments cover the full amount.'), 'unpaid');
                }
                $this->inventory->dispatchOrder($order, $actor);
                $order->forceFill([
                    'fulfillment_status' => FulfillmentStatus::Dispatched,
                    'dispatched_at' => now(),
                    'reservation_expires_at' => null,
                    'needs_attention' => false,
                    'attention_reason' => null,
                ])->save();
                OrderEvent::create(['order_id' => $order->id, 'type' => 'dispatched', 'actor_id' => $actor->id, 'customer_visible' => true]);
                $invoice = $this->receivables->issueInvoice($order, $actor);
                OrderEvent::create(['order_id' => $order->id, 'type' => 'invoiced', 'actor_id' => $actor->id, 'customer_visible' => true, 'data' => ['number' => $invoice->number]]);
                app(PaymentService::class)->refreshOrderPayment($order);

                return $order;
            });
        } catch (BusinessRuleException $e) {
            if ($e->reasonCode === 'allocation_blocked') {
                Order::whereKey($order->id)->update(['needs_attention' => true, 'attention_reason' => 'allocation_blocked']);
            }
            throw $e;
        }
    }

    /** Delivery is recorded on its own; for COD it does not mean the cash reached the company. */
    public function deliver(Order $order, User $actor): Order
    {
        return $this->transition($order, FulfillmentStatus::Delivered, $actor, fn (Order $o) => $o->delivered_at = now());
    }

    public function cancel(Order $order, string $reason, ?User $actor, bool $system = false): Order
    {
        return DB::transaction(function () use ($order, $reason, $actor, $system) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->isCancelled()) {
                return $order; // repeat-safe: stock is released once
            }
            $this->assertTransition($order, FulfillmentStatus::Cancelled);
            if ($actor && $actor->isPharmacy()) {
                if ($actor->pharmacy_id !== $order->pharmacy_id || $order->fulfillment_status !== FulfillmentStatus::Placed || $order->paid_minor > 0
                    || TransferSubmission::where('order_id', $order->id)->where('status', 'submitted')->exists()) {
                    throw new BusinessRuleException(__('This order can no longer be cancelled online. Please contact us.'));
                }
            }
            $this->inventory->releaseOrder($order, $actor, $reason);
            $order->forceFill([
                'fulfillment_status' => FulfillmentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'reservation_expires_at' => null,
                'needs_attention' => false,
                'attention_reason' => null,
            ])->save();
            OrderEvent::create(['order_id' => $order->id, 'type' => $system ? 'expired' : 'cancelled', 'actor_id' => $actor?->id, 'customer_visible' => true, 'data' => ['reason' => $reason]]);
            // Money already verified for an order that will never be invoiced: finance decides (refund / keep as credit).
            foreach (Payment::where('order_id', $order->id)->where('status', 'posted')->get() as $payment) {
                if ($payment->unappliedMinor() > 0) {
                    $this->receivables->openFinanceItem('advance_on_cancelled_order', $order->pharmacy_id, $order, $payment, null, $payment->unappliedMinor());
                }
            }
            foreach (TransferSubmission::where('order_id', $order->id)->where('status', 'submitted')->get() as $submission) {
                $this->receivables->openFinanceItem('late_transfer', $order->pharmacy_id, $order, null, $submission->id, $submission->claimed_amount_minor);
            }
            Audit::log('order.cancelled', $order, null, ['reference' => $order->reference], $reason, $actor?->id);

            return $order;
        });
    }

    /**
     * Scheduled: free stock held by unpaid bank-transfer orders past their
     * window. Orders with a receipt under review or a partial payment are
     * never cancelled silently — they are flagged for staff instead.
     * Running it again does nothing new.
     *
     * @return array{cancelled: int, flagged: int}
     */
    public function expireReservations(): array
    {
        $cancelled = 0;
        $flagged = 0;
        $ids = Order::where('payment_method', PaymentMethod::BankTransfer)
            ->whereIn('fulfillment_status', [FulfillmentStatus::Placed, FulfillmentStatus::Confirmed, FulfillmentStatus::Preparing])
            ->whereNotNull('reservation_expires_at')->where('reservation_expires_at', '<=', now())
            ->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$cancelled, &$flagged) {
                $order = Order::lockForUpdate()->find($id);
                if (! $order || ! $order->fulfillment_status->isOpen() || $order->reservation_expires_at === null || $order->reservation_expires_at->isFuture()) {
                    return;
                }
                if ($order->paid_minor - $order->refunded_minor >= $order->total_minor) {
                    $order->forceFill(['reservation_expires_at' => null])->save();

                    return;
                }
                $protected = $order->paid_minor > 0 || TransferSubmission::where('order_id', $order->id)->where('status', 'submitted')->exists();
                if ($protected) {
                    if (! $order->needs_attention || $order->attention_reason !== 'reservation_expired_protected') {
                        $order->forceFill(['needs_attention' => true, 'attention_reason' => 'reservation_expired_protected'])->save();
                        OrderEvent::create(['order_id' => $order->id, 'type' => 'reservation_review', 'customer_visible' => false]);
                        StaffNotifier::notify('order.reservation_review', 'orders.manage', route('staff.orders.show', $order, false), ['reference' => $order->reference], null, $order);
                        $flagged++;
                    }

                    return;
                }
                $this->cancel($order, __('Payment was not received within the reservation window.'), null, true);
                $cancelled++;
            });
        }

        return ['cancelled' => $cancelled, 'flagged' => $flagged];
    }

    /**
     * Record an inspected return for a dispatched order.
     *
     * @param  list<array{allocation_id: int, quantity: int, disposition: string}>  $lines
     */
    public function recordReturn(Order $order, array $lines, ?string $note, User $actor): OrderReturn
    {
        return DB::transaction(function () use ($order, $lines, $note, $actor) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->fulfillment_status, [FulfillmentStatus::Dispatched, FulfillmentStatus::Delivered], true)) {
                throw new BusinessRuleException(__('Only dispatched orders can have returns.'));
            }
            $lines = array_values(array_filter($lines, fn ($l) => (int) ($l['quantity'] ?? 0) > 0));
            if ($lines === []) {
                throw new BusinessRuleException(__('Enter at least one returned quantity.'));
            }
            $return = OrderReturn::create(['order_id' => $order->id, 'inspected_by' => $actor->id, 'note' => $note]);
            foreach ($lines as $line) {
                $allocation = OrderAllocation::where('order_id', $order->id)->findOrFail($line['allocation_id']);
                $this->inventory->returnUnits($allocation, (int) $line['quantity'], $line['disposition'], $actor, $note);
                OrderReturnItem::create([
                    'order_return_id' => $return->id,
                    'order_item_id' => $allocation->order_item_id,
                    'order_allocation_id' => $allocation->id,
                    'quantity' => (int) $line['quantity'],
                    'disposition' => $line['disposition'],
                ]);
                OrderItem::whereKey($allocation->order_item_id)->increment('returned_quantity', (int) $line['quantity']);
            }
            $ordered = (int) OrderItem::where('order_id', $order->id)->sum('quantity');
            $returned = (int) OrderItem::where('order_id', $order->id)->sum('returned_quantity');
            $order->forceFill(['return_status' => $returned >= $ordered ? 'full' : 'partial'])->save();
            OrderEvent::create(['order_id' => $order->id, 'type' => 'return_recorded', 'actor_id' => $actor->id, 'customer_visible' => true]);
            StaffNotifier::notify('order.return_recorded', 'payments.manage', route('staff.orders.show', $order, false), ['reference' => $order->reference], null, $order);
            Audit::log('order.return_recorded', $return, null, ['order' => $order->reference, 'lines' => $lines], $note, $actor->id);

            return $return;
        });
    }

    private function transition(Order $order, FulfillmentStatus $to, User $actor, ?\Closure $extra = null): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $extra) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->fulfillment_status === $to) {
                return $order;
            }
            $this->assertTransition($order, $to);
            $order->fulfillment_status = $to;
            if ($extra) {
                $extra($order);
            }
            $order->save();
            OrderEvent::create(['order_id' => $order->id, 'type' => $to->value, 'actor_id' => $actor->id, 'customer_visible' => true]);

            return $order;
        });
    }

    private function assertTransition(Order $order, FulfillmentStatus $to): void
    {
        if (! $order->fulfillment_status->canTransitionTo($to)) {
            throw new BusinessRuleException(__('This order cannot move from ":from" to ":to".', ['from' => $order->fulfillment_status->label(), 'to' => $to->label()]), 'bad_transition');
        }
    }
}
