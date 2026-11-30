<?php

namespace App\Services;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CheckoutChangedException;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Pharmacy;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CheckoutService
{
    public function __construct(private CartService $carts, private InventoryService $inventory, private Settings $settings) {}

    /**
     * Server-side view of the cart: current prices, availability, changes
     * since the buyer last reviewed it, and totals.
     *
     * @return array{lines: list<array<string, mixed>>, changes: list<array<string, mixed>>, subtotal_minor: int, delivery_fee_minor: int, tax_minor: int, total_minor: int, tax_rate_bp: int, currency: string, empty: bool}
     */
    public function quote(Pharmacy $pharmacy): array
    {
        $cart = $this->carts->cart($pharmacy);
        $items = CartItem::where('cart_id', $cart->id)
            ->with(['product' => fn ($q) => $q->withAvailability()->with(['manufacturer', 'primaryImage'])])
            ->orderBy('id')->get();
        $lines = [];
        $changes = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $product = $item->product;
            $purchasable = $product->is_active && $product->archived_at === null;
            $available = $purchasable ? (int) $product->available_quantity : 0;
            $line = [
                'item_id' => $item->id,
                'product_id' => $product->id,
                'product' => $product,
                'name' => $product->name,
                'barcode' => $product->barcode,
                'unit' => $product->unit,
                'quantity' => $item->quantity,
                'unit_price_minor' => $product->sale_price_minor,
                'seen_price_minor' => $item->seen_price_minor,
                'available' => $available,
                'purchasable' => $purchasable,
                'line_total_minor' => $product->sale_price_minor * $item->quantity,
                'issue' => null,
            ];
            if (! $purchasable) {
                $line['issue'] = 'unavailable';
                $changes[] = ['type' => 'unavailable', 'product_id' => $product->id, 'name' => $product->name];
            } elseif ($available < $item->quantity) {
                $line['issue'] = 'insufficient';
                $changes[] = ['type' => 'quantity', 'product_id' => $product->id, 'name' => $product->name, 'requested' => $item->quantity, 'available' => $available];
            }
            if ($purchasable && $product->sale_price_minor !== $item->seen_price_minor) {
                $line['issue'] ??= 'price';
                $changes[] = ['type' => 'price', 'product_id' => $product->id, 'name' => $product->name, 'old_minor' => $item->seen_price_minor, 'new_minor' => $product->sale_price_minor];
            }
            if ($purchasable) {
                $subtotal += $line['line_total_minor'];
            }
            $lines[] = $line;
        }

        return ['lines' => $lines, 'changes' => $changes, 'empty' => $lines === []] + $this->totals($subtotal);
    }

    /** @return array{subtotal_minor: int, delivery_fee_minor: int, tax_minor: int, total_minor: int, tax_rate_bp: int, currency: string} */
    public function totals(int $subtotal): array
    {
        $fee = (int) config('sendian.delivery.fee_minor');
        $freeFrom = config('sendian.delivery.free_from_minor');
        if ($subtotal === 0 || ($freeFrom !== null && $subtotal >= (int) $freeFrom)) {
            $fee = 0;
        }
        $rate = config('sendian.tax.enabled') ? (int) config('sendian.tax.rate_bp') : 0;
        $base = $subtotal + (config('sendian.tax.applies_to_delivery') ? $fee : 0);
        $tax = Money::percentage($base, $rate);

        return [
            'subtotal_minor' => $subtotal,
            'delivery_fee_minor' => $fee,
            'tax_minor' => $tax,
            'total_minor' => $subtotal + $fee + $tax,
            'tax_rate_bp' => $rate,
            'currency' => Money::currency(),
        ];
    }

    /** Buyer accepts the surfaced changes: prices are re-seen, quantities clamped, dead lines removed. */
    public function acknowledgeChanges(Pharmacy $pharmacy): void
    {
        DB::transaction(function () use ($pharmacy) {
            foreach ($this->quote($pharmacy)['lines'] as $line) {
                $item = CartItem::find($line['item_id']);
                if (! $item) {
                    continue;
                }
                if (! $line['purchasable'] || $line['available'] === 0) {
                    $item->delete();

                    continue;
                }
                $item->update([
                    'quantity' => min($item->quantity, $line['available']),
                    'seen_price_minor' => $line['unit_price_minor'],
                ]);
            }
        });
    }

    /**
     * Place the order. Retry-safe: the same idempotency key returns the same
     * order. The order, its lines and the stock reservation commit together.
     */
    public function place(User $user, string $paymentMethod, string $idempotencyKey, ?string $note = null): Order
    {
        return DB::transaction(function () use ($user, $paymentMethod, $idempotencyKey, $note) {
            // Serialises checkouts of one pharmacy and re-reads its state.
            $pharmacy = Pharmacy::lockForUpdate()->find($user->pharmacy_id);
            $user->setRelation('pharmacy', $pharmacy);
            $existing = Order::where('pharmacy_id', $pharmacy?->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
            if (! $user->canShop()) {
                throw new BusinessRuleException(__('Your account is not currently able to place orders.'), 'not_eligible');
            }
            $method = PaymentMethod::tryFrom($paymentMethod);
            if (! $method || ! in_array($method->value, $this->settings->enabledPaymentMethods(), true)) {
                throw new BusinessRuleException(__('The selected payment method is not available. Please choose another one.'), 'payment_method_unavailable');
            }
            foreach (['phone', 'address_line', 'city'] as $field) {
                if (trim((string) $pharmacy->{$field}) === '') {
                    throw new BusinessRuleException(__('Complete your delivery details before placing an order.'), 'delivery_details');
                }
            }
            $quote = $this->quote($pharmacy);
            if ($quote['empty']) {
                throw new BusinessRuleException(__('Your cart is empty.'), 'empty_cart');
            }
            if ($quote['changes'] !== []) {
                throw new CheckoutChangedException($quote['changes']);
            }

            $reference = 'SO-'.now(config('sendian.timezone'))->format('Y').'-'.str_pad((string) DB::scalar("SELECT nextval('order_reference_seq')"), 6, '0', STR_PAD_LEFT);
            $payment = $this->settings->get(Settings::PAYMENT);
            $order = Order::create([
                'reference' => $reference,
                'pharmacy_id' => $pharmacy->id,
                'placed_by' => $user->id,
                'idempotency_key' => $idempotencyKey,
                'currency' => $quote['currency'],
                'subtotal_minor' => $quote['subtotal_minor'],
                'delivery_fee_minor' => $quote['delivery_fee_minor'],
                'adjustment_minor' => 0,
                'tax_minor' => $quote['tax_minor'],
                'total_minor' => $quote['total_minor'],
                'tax_rate_bp' => $quote['tax_rate_bp'],
                'tax_label' => config('sendian.tax.label'),
                'payment_method' => $method,
                'fulfillment_status' => FulfillmentStatus::Placed,
                'payment_status' => PaymentStatus::AwaitingPayment,
                'shipping_snapshot' => $pharmacy->shippingSnapshot(),
                'bank_snapshot' => $method === PaymentMethod::BankTransfer ? $payment['bank'] : null,
                'customer_note' => $note,
                'reservation_expires_at' => $method === PaymentMethod::BankTransfer
                    ? now()->addMinutes((int) config('sendian.inventory.reservation_minutes')) : null,
            ]);
            $items = [];
            foreach ($quote['lines'] as $line) {
                $items[] = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product_id'],
                    'product_name' => $line['name'],
                    'barcode' => $line['barcode'],
                    'unit' => $line['unit'],
                    'manufacturer_name' => $line['product']->manufacturer?->name,
                    'unit_price_minor' => $line['unit_price_minor'],
                    'quantity' => $line['quantity'],
                    'line_total_minor' => $line['line_total_minor'],
                ]);
            }
            try {
                $this->inventory->reserveForOrder($order, $items, $user);
            } catch (BusinessRuleException $e) {
                if ($e->reasonCode === 'insufficient_stock') {
                    // Lost a race for the last units: nothing is written, the buyer reviews the new quantity.
                    throw new CheckoutChangedException([[
                        'type' => 'quantity',
                        'product_id' => $e->context['product_id'],
                        'name' => collect($quote['lines'])->firstWhere('product_id', $e->context['product_id'])['name'] ?? '',
                        'requested' => $e->context['requested'],
                        'available' => $e->context['available'],
                    ]]);
                }
                throw $e;
            }
            OrderEvent::create(['order_id' => $order->id, 'type' => 'placed', 'actor_id' => $user->id, 'customer_visible' => true]);
            CartItem::where('cart_id', $this->carts->cart($pharmacy)->id)->delete();
            StaffNotifier::notify('order.placed', 'orders.manage', route('staff.orders.show', $order, false), ['reference' => $reference, 'pharmacy' => $pharmacy->name], $pharmacy, $order);

            return $order;
        });
    }
}
