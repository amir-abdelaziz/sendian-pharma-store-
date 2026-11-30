<?php

namespace Tests\Feature;

use App\Enums\FulfillmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CheckoutChangedException;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\StaffNotification;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private function batch(int $productId, string $number): InventoryBatch
    {
        return InventoryBatch::where('product_id', $productId)->where('batch_number', $number)->sole();
    }

    public function test_fefo_allocation_skips_expired_and_quarantined_batches_with_a_stable_tie_breaker(): void
    {
        $this->enablePayments();
        $inventory = app(InventoryService::class);
        $product = $this->product(1000);
        $this->stock($product, 50, 'EXPIRED', '-1 day');
        $this->stock($product, 50, 'QUARANTINED', '+1 month');
        $this->stock($product, 5, 'SOONEST', '+2 months');
        $this->stock($product, 5, 'TIE-FIRST', '+6 months');   // same expiry as TIE-SECOND, created first
        $this->stock($product, 5, 'TIE-SECOND', '+6 months');
        $this->stock($product, 50, 'LATEST', '+2 years');
        $inventory->quarantine($this->batch($product->id, 'QUARANTINED'), 'recall', $this->staff('inventory'));

        // Saleable = 65: expired and quarantined stock is not offered.
        $this->assertSame(65, $product->availableQuantity());
        $buyer = $this->pharmacyUser();
        $order = $this->placeOrder($buyer, [$product->id => 12]);
        $allocated = $order->allocations()->with('batch')->orderBy('id')->get()->map(fn ($a) => [$a->batch->batch_number, $a->quantity])->all();
        $this->assertSame([['SOONEST', 5], ['TIE-FIRST', 5], ['TIE-SECOND', 2]], $allocated);
        $this->assertSame(0, $this->batch($product->id, 'EXPIRED')->quantity_reserved);
        $this->assertSame(0, $this->batch($product->id, 'QUARANTINED')->quantity_reserved);
        $this->assertSame(53, $product->availableQuantity());
        // On-hand is untouched by a reservation.
        $this->assertSame(165, (int) InventoryBatch::where('product_id', $product->id)->sum('quantity_on_hand'));

        // Asking for more than the saleable quantity fails and reserves nothing.
        $before = InventoryMovement::count();
        try {
            $this->placeOrder($this->pharmacyUser(), [$product->id => 54]);
            $this->fail('oversold');
        } catch (CheckoutChangedException $e) {
            $this->assertSame(53, $e->changes[0]['available']);
        }
        $this->assertSame($before, InventoryMovement::count());
        $this->assertSame(1, Order::count());
    }

    public function test_cancellation_releases_stock_exactly_once(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 10);
        $buyer = $this->pharmacyUser();
        $order = $this->placeOrder($buyer, [$product->id => 4]);
        $batch = $this->batch($product->id, 'LOT-1');
        $this->assertSame([10, 4], [$batch->quantity_on_hand, $batch->quantity_reserved]);

        $orders = app(OrderService::class);
        $staff = $this->staff('orders');
        $orders->cancel($order, 'customer request', $staff);
        $orders->cancel($order, 'again', $staff);                 // repeated click
        app(InventoryService::class)->releaseOrder($order, $staff);  // direct second release
        $batch->refresh();
        $this->assertSame([10, 0], [$batch->quantity_on_hand, $batch->quantity_reserved]);
        $this->assertSame(1, InventoryMovement::where('order_id', $order->id)->where('type', 'release')->count());
        $this->assertSame(['released'], $order->allocations()->pluck('status')->unique()->all());
        $this->assertSame(10, $product->availableQuantity());
        // A cancelled order cannot be dispatched.
        $this->expectException(BusinessRuleException::class);
        $orders->dispatch($order, $staff);
    }

    public function test_dispatch_consumes_the_reservation_once_and_issues_the_invoice(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 10);
        $order = $this->placeOrder($this->pharmacyUser(), [$product->id => 4]);
        $staff = $this->staff('orders');
        $orders = app(OrderService::class);
        $orders->confirm($order, $staff);
        $orders->startPreparing($order, $staff);
        $orders->dispatch($order, $staff);
        $orders->dispatch($order, $staff); // double click
        $batch = $this->batch($product->id, 'LOT-1');
        $this->assertSame([6, 0], [$batch->quantity_on_hand, $batch->quantity_reserved]);
        $this->assertSame(1, InventoryMovement::where('order_id', $order->id)->where('type', 'dispatch')->count());
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        $this->assertSame(FulfillmentStatus::Dispatched, $order->fresh()->fulfillment_status);
        // Transitions cannot be skipped or reversed.
        $this->expectException(BusinessRuleException::class);
        $orders->confirm($order, $staff);
    }

    public function test_an_expired_or_quarantined_allocation_is_replaced_at_dispatch_or_blocks_it(): void
    {
        $this->enablePayments();
        $inventory = app(InventoryService::class);
        $orders = app(OrderService::class);
        $staff = $this->staff('orders');
        $product = $this->product(1000);
        $this->stock($product, 5, 'FIRST', '+3 months');
        $this->stock($product, 5, 'SECOND', '+9 months');
        $order = $this->placeOrder($this->pharmacyUser(), [$product->id => 4]);
        $this->assertSame('FIRST', $order->allocations()->with('batch')->sole()->batch->batch_number);
        $orders->confirm($order, $staff);
        $orders->startPreparing($order, $staff);

        // The reserved batch is quarantined before dispatch: the order is flagged…
        $inventory->quarantine($this->batch($product->id, 'FIRST'), 'recall', $this->staff('inventory'));
        $this->assertTrue($order->fresh()->needs_attention);
        // …and dispatch swaps the allocation to the other saleable batch in one transaction.
        $orders->dispatch($order, $staff);
        $first = $this->batch($product->id, 'FIRST');
        $second = $this->batch($product->id, 'SECOND');
        $this->assertSame([5, 0], [$first->quantity_on_hand, $first->quantity_reserved]);
        $this->assertSame([1, 0], [$second->quantity_on_hand, $second->quantity_reserved]);
        $this->assertSame(['dispatched' => 4], OrderAllocation::where('order_id', $order->id)->where('status', 'dispatched')->get()->groupBy('status')->map->sum('quantity')->all());
        $this->assertFalse($order->fresh()->needs_attention);

        // Second order: its only batch expires and there is nothing to replace it with → blocked, nothing changes.
        $other = $this->product(1000);
        $this->stock($other, 3, 'ONLY', '+10 days');
        $blocked = $this->placeOrder($this->pharmacyUser(), [$other->id => 3]);
        $orders->confirm($blocked, $staff);
        $orders->startPreparing($blocked, $staff);
        $this->travel(11)->days();
        try {
            $orders->dispatch($blocked, $staff);
            $this->fail('dispatched expired stock');
        } catch (BusinessRuleException $e) {
            $this->assertSame('allocation_blocked', $e->reasonCode);
        }
        $only = $this->batch($other->id, 'ONLY');
        $this->assertSame([3, 3], [$only->quantity_on_hand, $only->quantity_reserved]);
        $blocked->refresh();
        $this->assertSame(FulfillmentStatus::Preparing, $blocked->fulfillment_status);
        $this->assertSame([true, 'allocation_blocked'], [$blocked->needs_attention, $blocked->attention_reason]);
        $this->assertNull($blocked->invoice);
        $this->actingAs($staff)->get('/staff/orders?attention=1')->assertSee($blocked->reference);
    }

    public function test_reservation_expiry_cancels_unpaid_orders_protects_reviewed_ones_and_is_repeat_safe(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 30);
        $payments = app(PaymentService::class);
        $finance = $this->staff('finance');
        $idle = $this->placeOrder($this->pharmacyUser(), [$product->id => 5], 'bank_transfer');
        $u2 = $this->pharmacyUser();
        $underReview = $this->placeOrder($u2, [$product->id => 5], 'bank_transfer');
        $payments->submitTransfer($underReview, $u2, 'TRF-REVIEW', null, null);
        $u3 = $this->pharmacyUser();
        $partial = $this->placeOrder($u3, [$product->id => 5], 'bank_transfer');
        $payments->acceptTransfer($payments->submitTransfer($partial, $u3, 'TRF-PART', null, null), 1000, 'TRF-PART', now()->toDateString(), $finance);
        $cod = $this->placeOrder($this->pharmacyUser(), [$product->id => 5], 'cod');
        $this->assertSame(10, $product->availableQuantity());

        // Inside the window nothing happens.
        $this->artisan('sendian:expire-reservations')->assertExitCode(0);
        $this->assertSame(FulfillmentStatus::Placed, $idle->fresh()->fulfillment_status);

        $this->travel(config('sendian.inventory.reservation_minutes') + 1)->minutes();
        $this->artisan('sendian:expire-reservations')->expectsOutputToContain('Cancelled 1 unpaid order(s); flagged 2')->assertExitCode(0);
        $this->assertSame(FulfillmentStatus::Cancelled, $idle->fresh()->fulfillment_status);
        $this->assertSame(15, $product->availableQuantity(), 'only the idle order released its stock');
        foreach ([$underReview, $partial] as $protected) {
            $protected->refresh();
            $this->assertSame(FulfillmentStatus::Placed, $protected->fulfillment_status);
            $this->assertSame([true, 'reservation_expired_protected'], [$protected->needs_attention, $protected->attention_reason]);
        }
        $this->assertSame(FulfillmentStatus::Placed, $cod->fresh()->fulfillment_status, 'COD orders have no payment window');
        $this->actingAs($this->staff('orders'))->get('/staff/orders?attention=1')->assertSee($underReview->reference)->assertSee($partial->reference)->assertDontSee($idle->reference);

        // Running it again changes nothing and raises no duplicate notifications.
        $movements = InventoryMovement::count();
        $notifications = StaffNotification::count();
        $this->artisan('sendian:expire-reservations')->expectsOutputToContain('Cancelled 0 unpaid order(s); flagged 0');
        $this->assertSame($movements, InventoryMovement::count());
        $this->assertSame($notifications, StaffNotification::count());
        $this->assertSame(15, $product->availableQuantity());
    }

    public function test_inspected_returns_adjust_stock_exactly_once_per_decision(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 20);
        $order = $this->placeOrder($this->pharmacyUser(), [$product->id => 10]);
        $staff = $this->staff('orders');
        $orders = app(OrderService::class);
        $orders->confirm($order, $staff);
        $orders->startPreparing($order, $staff);
        $orders->dispatch($order, $staff);
        $allocation = $order->allocations()->sole();
        $batch = $this->batch($product->id, 'LOT-1');
        $this->assertSame(10, $batch->quantity_on_hand);

        // 3 back to saleable stock, 2 quarantined for a decision, 1 discarded.
        $this->actingAs($staff)->post("/staff/orders/{$order->id}/returns", ['lines' => [['allocation_id' => $allocation->id, 'quantity' => 3, 'disposition' => 'restock']], 'note' => 'sealed'])->assertSessionHasNoErrors();
        $orders->recordReturn($order, [['allocation_id' => $allocation->id, 'quantity' => 2, 'disposition' => 'quarantine']], 'open box', $staff);
        $orders->recordReturn($order, [['allocation_id' => $allocation->id, 'quantity' => 1, 'disposition' => 'discard']], 'damaged', $staff);

        $this->assertSame(13, $batch->fresh()->quantity_on_hand);
        $hold = $this->batch($product->id, 'LOT-1/RTN');
        $this->assertSame(2, $hold->quantity_on_hand);
        $this->assertNotNull($hold->quarantined_at);
        $this->assertSame(13, $product->availableQuantity(), 'quarantined returns are not saleable');
        $this->assertSame(6, $allocation->fresh()->returned_quantity);
        $this->assertSame(6, $order->items()->sole()->returned_quantity);
        $this->assertSame('partial', $order->fresh()->return_status);
        $this->assertSame(3, InventoryMovement::where('order_id', $order->id)->where('type', 'return')->count());

        // Cannot return more than was dispatched, and nothing changes when it is refused.
        try {
            $orders->recordReturn($order, [['allocation_id' => $allocation->id, 'quantity' => 5, 'disposition' => 'restock']], null, $staff);
            $this->fail('over-return accepted');
        } catch (BusinessRuleException) {
            $this->assertSame(13, $batch->fresh()->quantity_on_hand);
        }
        $orders->recordReturn($order, [['allocation_id' => $allocation->id, 'quantity' => 4, 'disposition' => 'restock']], null, $staff);
        $this->assertSame('full', $order->fresh()->return_status);
        $this->assertSame(17, $batch->fresh()->quantity_on_hand);

        // Trace: the batch page lists the order and pharmacy it went to.
        $this->actingAs($this->staff('inventory'))->get('/staff/inventory/'.$batch->id)->assertOk()->assertSee($order->reference)->assertSee($order->pharmacy->name);
    }

    public function test_receipts_counts_and_quarantine_are_attributed_and_keep_quantities_consistent(): void
    {
        $staff = $this->staff('inventory');
        $product = $this->product(1000);
        $this->actingAs($staff)->post('/staff/inventory', ['barcode' => $product->barcode, 'batch_number' => 'B1', 'expiry_date' => now()->addYear()->toDateString(), 'quantity' => 10, 'location' => 'A-1'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post('/staff/inventory', ['barcode' => $product->barcode, 'batch_number' => 'B1', 'expiry_date' => now()->addYear()->toDateString(), 'quantity' => 5])->assertSessionHasNoErrors();
        $batch = $this->batch($product->id, 'B1');
        $this->assertSame(15, $batch->quantity_on_hand);
        // Same batch number with another expiry date is refused.
        $this->actingAs($staff)->post('/staff/inventory', ['barcode' => $product->barcode, 'batch_number' => 'B1', 'expiry_date' => now()->addYears(2)->toDateString(), 'quantity' => 5])->assertSessionHas('error');
        $this->actingAs($staff)->from('/x')->post('/staff/inventory', ['barcode' => $product->barcode, 'batch_number' => 'B2', 'expiry_date' => now()->subDay()->toDateString(), 'quantity' => 5])->assertSessionHasErrors('expiry_date');

        $this->enablePayments();
        $this->placeOrder($this->pharmacyUser(), [$product->id => 6]);
        // A count below the reserved quantity is refused; a valid count is recorded with actor and reason.
        $this->actingAs($staff)->put("/staff/inventory/{$batch->id}", ['action' => 'adjust', 'quantity' => 5, 'reason' => 'count'])->assertSessionHas('error');
        $this->actingAs($staff)->put("/staff/inventory/{$batch->id}", ['action' => 'adjust', 'quantity' => 12, 'reason' => 'Cycle count'])->assertSessionHasNoErrors();
        $movement = InventoryMovement::where('type', 'adjustment')->sole();
        $this->assertSame([-3, 12, 6, $staff->id, 'Cycle count'], [$movement->on_hand_delta, $movement->on_hand_after, $movement->reserved_after, $movement->actor_id, $movement->reason]);
        $this->assertSame(6, $product->availableQuantity());

        $this->actingAs($staff)->put("/staff/inventory/{$batch->id}", ['action' => 'quarantine', 'reason' => 'Temperature excursion'])->assertSessionHasNoErrors();
        $this->assertSame(0, $product->availableQuantity());
        $this->actingAs($staff)->put("/staff/inventory/{$batch->id}", ['action' => 'release', 'reason' => 'QA cleared'])->assertSessionHasNoErrors();
        $this->assertSame(6, $product->availableQuantity());
        $this->assertSame(['receipt', 'receipt', 'reservation', 'adjustment', 'quarantine', 'unquarantine'], InventoryMovement::orderBy('id')->get()->map(fn ($m) => $m->type->value)->all());

        // The database itself refuses inconsistent quantities.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => InventoryBatch::whereKey($batch->id)->update(['quantity_reserved' => 999]));
    }

    public function test_low_stock_and_expiry_views_use_the_configured_thresholds(): void
    {
        config(['sendian.inventory.low_stock_threshold' => 10, 'sendian.inventory.expiry_warning_days' => 60]);
        $low = $this->product(1000, 8, ['name' => 'Low stock product']);
        $plenty = $this->product(1000, 500, ['name' => 'Plenty product']);
        $soon = $this->product(1000, null, ['name' => 'Expiring soon product']);
        $this->stock($soon, 100, 'SOON', '+30 days');
        $staff = $this->staff('inventory');
        $this->actingAs($staff)->get('/staff/inventory?view=low')->assertSee('Low stock product')->assertDontSee('Plenty product');
        $this->actingAs($staff)->get('/staff/inventory?view=expiring')->assertSee('Expiring soon product')->assertDontSee('Plenty product');
        // The dashboard counters match the queues they link to.
        $this->actingAs($staff)->get('/staff')->assertSee('view=low', false)->assertSee('view=expiring', false);
        config(['sendian.inventory.low_stock_threshold' => 5]);
        $this->actingAs($staff)->get('/staff/inventory?view=low')->assertDontSee('Low stock product');
    }
}
