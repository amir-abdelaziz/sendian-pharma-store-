<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Import;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Every stock change goes through this class, inside a transaction, with the
 * affected batch rows locked (SELECT … FOR UPDATE) and a movement row written.
 * Batches are always locked in (product_id, expiry_date, id) order so two
 * concurrent orders cannot deadlock or reserve the same unit.
 */
class InventoryService
{
    public function receive(Product $product, string $batchNumber, CarbonInterface|string $expiry, int $quantity, ?string $location, ?User $actor, ?string $reason = null, ?Import $import = null): InventoryBatch
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException(__('Quantity must be greater than zero.'));
        }
        $expiryDate = is_string($expiry) ? $expiry : $expiry->toDateString();

        return DB::transaction(function () use ($product, $batchNumber, $expiryDate, $quantity, $location, $actor, $reason, $import) {
            $batchNumber = trim($batchNumber);
            // Serialise creation of the same batch.
            DB::select('SELECT pg_advisory_xact_lock(?, hashtext(?))', [$product->id, $batchNumber]);
            $batch = InventoryBatch::where('product_id', $product->id)->where('batch_number', $batchNumber)->lockForUpdate()->first();
            if ($batch && $batch->expiry_date->toDateString() !== $expiryDate) {
                throw new BusinessRuleException(__('Batch :batch already exists with a different expiry date.', ['batch' => $batchNumber]), 'batch_expiry_mismatch');
            }
            $batch ??= InventoryBatch::create([
                'product_id' => $product->id,
                'batch_number' => $batchNumber,
                'expiry_date' => $expiryDate,
                'location' => $location,
            ]);
            if ($location && $batch->location !== $location) {
                $batch->location = $location;
            }
            $this->move($batch, MovementType::Receipt, $quantity, 0, $actor, $reason, null, $import);

            return $batch;
        });
    }

    /** Stock count: set the physical quantity of a batch. */
    public function adjust(InventoryBatch $batch, int $newOnHand, string $reason, User $actor): InventoryBatch
    {
        return DB::transaction(function () use ($batch, $newOnHand, $reason, $actor) {
            $batch = InventoryBatch::lockForUpdate()->findOrFail($batch->id);
            if ($newOnHand < 0) {
                throw new BusinessRuleException(__('Quantity cannot be negative.'));
            }
            if ($newOnHand < $batch->quantity_reserved) {
                throw new BusinessRuleException(__('The counted quantity is lower than the quantity reserved for orders (:reserved).', ['reserved' => $batch->quantity_reserved]));
            }
            if ($newOnHand !== $batch->quantity_on_hand) {
                $this->move($batch, MovementType::Adjustment, $newOnHand - $batch->quantity_on_hand, 0, $actor, $reason);
            }

            return $batch;
        });
    }

    public function quarantine(InventoryBatch $batch, string $reason, User $actor): void
    {
        DB::transaction(function () use ($batch, $reason, $actor) {
            $batch = InventoryBatch::lockForUpdate()->findOrFail($batch->id);
            if ($batch->quarantined_at !== null) {
                return;
            }
            $batch->quarantined_at = now();
            $batch->quarantine_reason = $reason;
            $this->move($batch, MovementType::Quarantine, 0, 0, $actor, $reason);
            // Orders holding a reservation on this batch need a decision at dispatch.
            Order::whereIn('id', OrderAllocation::where('inventory_batch_id', $batch->id)->where('status', 'reserved')->select('order_id'))
                ->update(['needs_attention' => true, 'attention_reason' => 'allocation_quarantined']);
        });
    }

    public function releaseFromQuarantine(InventoryBatch $batch, string $reason, User $actor): void
    {
        DB::transaction(function () use ($batch, $reason, $actor) {
            $batch = InventoryBatch::lockForUpdate()->findOrFail($batch->id);
            if ($batch->quarantined_at === null) {
                return;
            }
            $batch->quarantined_at = null;
            $batch->quarantine_reason = null;
            $this->move($batch, MovementType::Unquarantine, 0, 0, $actor, $reason);
        });
    }

    /**
     * Reserve stock for every line of an order, first-expiry-first-out.
     * Must run inside the transaction that creates the order.
     *
     * @param  iterable<OrderItem>  $items
     */
    public function reserveForOrder(Order $order, iterable $items, ?User $actor): void
    {
        $items = collect($items)->sortBy('product_id')->values();
        foreach ($items as $item) {
            $this->reserveItem($order, $item, $item->quantity, $actor);
        }
    }

    private function reserveItem(Order $order, OrderItem $item, int $needed, ?User $actor, ?int $excludeBatchId = null): void
    {
        $batches = InventoryBatch::where('product_id', $item->product_id)
            ->saleable()
            ->whereRaw('quantity_on_hand - quantity_reserved > 0')
            ->when($excludeBatchId, fn ($q) => $q->where('id', '!=', $excludeBatchId))
            ->orderBy('expiry_date')->orderBy('id')
            ->lockForUpdate()
            ->get();
        $available = (int) $batches->sum(fn (InventoryBatch $b) => $b->quantity_on_hand - $b->quantity_reserved);
        if ($available < $needed) {
            throw new BusinessRuleException(
                __('Only :available of :product is available.', ['available' => $available, 'product' => $item->product_name]),
                'insufficient_stock',
                ['product_id' => $item->product_id, 'available' => $available, 'requested' => $needed],
            );
        }
        foreach ($batches as $batch) {
            if ($needed === 0) {
                break;
            }
            $take = min($needed, $batch->quantity_on_hand - $batch->quantity_reserved);
            $this->move($batch, MovementType::Reservation, 0, $take, $actor, null, $order);
            OrderAllocation::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'inventory_batch_id' => $batch->id,
                'quantity' => $take,
                'status' => 'reserved',
            ]);
            $needed -= $take;
        }
    }

    /** Give reserved stock back (cancellation / expiry). Safe to call twice: only 'reserved' allocations are touched. */
    public function releaseOrder(Order $order, ?User $actor, ?string $reason = null): int
    {
        return DB::transaction(function () use ($order, $actor, $reason) {
            $released = 0;
            $allocations = OrderAllocation::where('order_id', $order->id)->where('status', 'reserved')
                ->orderBy('inventory_batch_id')->lockForUpdate()->get();
            foreach ($allocations as $allocation) {
                $batch = InventoryBatch::lockForUpdate()->findOrFail($allocation->inventory_batch_id);
                $this->move($batch, MovementType::Release, 0, -$allocation->quantity, $actor, $reason, $order);
                $allocation->update(['status' => 'released']);
                $released += $allocation->quantity;
            }

            return $released;
        });
    }

    /**
     * Turn reservations into physical dispatch. A reservation sitting on a
     * batch that expired or was quarantined is replaced from other saleable
     * stock in the same transaction; if that is impossible the whole dispatch
     * is rolled back and the caller flags the order for staff.
     */
    public function dispatchOrder(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor) {
            $allocations = OrderAllocation::where('order_id', $order->id)->where('status', 'reserved')
                ->orderBy('inventory_batch_id')->lockForUpdate()->get();
            if ($allocations->isEmpty()) {
                throw new BusinessRuleException(__('This order has no reserved stock to dispatch.'), 'nothing_to_dispatch');
            }
            foreach ($allocations as $allocation) {
                $batch = InventoryBatch::lockForUpdate()->findOrFail($allocation->inventory_batch_id);
                if (! $batch->isSaleable()) {
                    $this->move($batch, MovementType::Release, 0, -$allocation->quantity, $actor, __('Batch no longer saleable'), $order);
                    $allocation->update(['status' => 'released']);
                    $item = OrderItem::findOrFail($allocation->order_item_id);
                    try {
                        $this->reserveItem($order, $item, $allocation->quantity, $actor, $batch->id);
                    } catch (BusinessRuleException $e) {
                        throw new BusinessRuleException(
                            __('Batch :batch of :product is expired or quarantined and there is not enough other stock to replace it.', ['batch' => $batch->batch_number, 'product' => $item->product_name]),
                            'allocation_blocked',
                            ['product_id' => $item->product_id, 'batch_id' => $batch->id],
                        );
                    }
                }
            }
            $final = OrderAllocation::where('order_id', $order->id)->where('status', 'reserved')
                ->orderBy('inventory_batch_id')->lockForUpdate()->get();
            foreach ($final as $allocation) {
                $batch = InventoryBatch::lockForUpdate()->findOrFail($allocation->inventory_batch_id);
                $this->move($batch, MovementType::Dispatch, -$allocation->quantity, -$allocation->quantity, $actor, null, $order);
                $allocation->update(['status' => 'dispatched']);
            }
        });
    }

    /**
     * Record inspected returned units of one dispatched allocation.
     * restock → back into the original batch; quarantine → into a quarantined
     * "<batch>/RTN" batch awaiting a decision; discard → no stock change.
     */
    public function returnUnits(OrderAllocation $allocation, int $quantity, string $disposition, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($allocation, $quantity, $disposition, $actor, $reason) {
            $allocation = OrderAllocation::lockForUpdate()->findOrFail($allocation->id);
            if ($allocation->status !== 'dispatched') {
                throw new BusinessRuleException(__('Only dispatched stock can be returned.'));
            }
            if ($quantity <= 0 || $quantity > $allocation->quantity - $allocation->returned_quantity) {
                throw new BusinessRuleException(__('The returned quantity exceeds what was dispatched.'));
            }
            $batch = InventoryBatch::lockForUpdate()->findOrFail($allocation->inventory_batch_id);
            $order = Order::findOrFail($allocation->order_id);
            if ($disposition === 'restock') {
                $this->move($batch, MovementType::Return, $quantity, 0, $actor, $reason ?? __('Returned to saleable stock'), $order);
            } elseif ($disposition === 'quarantine') {
                $name = $batch->batch_number.'/RTN';
                DB::select('SELECT pg_advisory_xact_lock(?, hashtext(?))', [$batch->product_id, $name]);
                $hold = InventoryBatch::where('product_id', $batch->product_id)->where('batch_number', $name)->lockForUpdate()->first()
                    ?? InventoryBatch::create([
                        'product_id' => $batch->product_id,
                        'batch_number' => $name,
                        'expiry_date' => $batch->expiry_date,
                        'location' => $batch->location,
                        'quarantined_at' => now(),
                        'quarantine_reason' => __('Returned stock awaiting decision'),
                    ]);
                $this->move($hold, MovementType::Return, $quantity, 0, $actor, $reason ?? __('Returned into quarantine'), $order);
            } else {
                $this->move($batch, MovementType::Return, 0, 0, $actor, ($reason ? $reason.' — ' : '').__('Discarded: :qty', ['qty' => $quantity]), $order);
            }
            $allocation->increment('returned_quantity', $quantity);
        });
    }

    private function move(InventoryBatch $batch, MovementType $type, int $onHandDelta, int $reservedDelta, ?User $actor, ?string $reason = null, ?Order $order = null, ?Import $import = null): InventoryMovement
    {
        $onHand = $batch->quantity_on_hand + $onHandDelta;
        $reserved = $batch->quantity_reserved + $reservedDelta;
        if ($onHand < 0 || $reserved < 0 || $reserved > $onHand) {
            throw new BusinessRuleException(__('This stock change would make the batch quantities inconsistent.'), 'inconsistent_stock');
        }
        $batch->quantity_on_hand = $onHand;
        $batch->quantity_reserved = $reserved;
        $batch->save();

        return InventoryMovement::create([
            'inventory_batch_id' => $batch->id,
            'product_id' => $batch->product_id,
            'type' => $type,
            'on_hand_delta' => $onHandDelta,
            'reserved_delta' => $reservedDelta,
            'on_hand_after' => $onHand,
            'reserved_after' => $reserved,
            'order_id' => $order?->id,
            'import_id' => $import?->id,
            'actor_id' => $actor?->id,
            'reason' => $reason,
        ]);
    }
}
