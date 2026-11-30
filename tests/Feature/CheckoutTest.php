<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\CheckoutChangedException;
use App\Livewire\CartPage;
use App\Livewire\Catalog;
use App\Livewire\Checkout;
use App\Models\AuditLog;
use App\Models\CartItem;
use App\Models\Order;
use App\Services\CartService;
use App\Services\CatalogService;
use App\Services\CheckoutService;
use App\Services\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_totals_are_calculated_on_the_server_with_documented_rounding_and_snapshots(): void
    {
        $this->enablePayments();
        $buyer = $this->pharmacyUser();
        $a = $this->product(333, 100, ['name' => 'Item A']);
        $b = $this->product(1999, 100, ['name' => 'Item B']);
        $order = $this->placeOrder($buyer, [$a->id => 3, $b->id => 1], 'bank_transfer');

        // subtotal 9.99 + 19.99 = 29.98; delivery 25.00; tax 15% of 54.98 = 8.247 → 8.25 (half-up)
        $this->assertSame([2998, 2500, 825, 6323], [$order->subtotal_minor, $order->delivery_fee_minor, $order->tax_minor, $order->total_minor]);
        $this->assertSame(['XTS', 1500, 'bank_transfer'], [$order->currency, $order->tax_rate_bp, $order->payment_method->value]);
        $this->assertMatchesRegularExpression('/^SO-\d{4}-\d{6}$/', $order->reference);
        $this->assertSame($buyer->pharmacy->name, $order->shipping_snapshot['pharmacy_name']);
        $this->assertSame('0001234', $order->bank_snapshot['account_number']);
        $this->assertSame(0, CartItem::count(), 'the cart is emptied when the order commits');
        $this->assertNotNull($order->reservation_expires_at);

        // Free-delivery threshold and tax-off configuration.
        config(['sendian.delivery.free_from_minor' => 2000, 'sendian.tax.enabled' => false]);
        $free = $this->placeOrder($buyer, [$b->id => 2], 'cod');
        $this->assertSame([3998, 0, 0, 3998], [$free->subtotal_minor, $free->delivery_fee_minor, $free->tax_minor, $free->total_minor]);
        $this->assertNull($free->bank_snapshot);
        // The database refuses totals that do not add up.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => Order::whereKey($order->id)->update(['total_minor' => 1]));
    }

    public function test_a_changed_price_is_surfaced_and_must_be_reviewed_before_the_order_is_placed(): void
    {
        $this->enablePayments();
        $buyer = $this->pharmacyUser();
        $product = $this->product(1000, 20, ['name' => 'Price mover']);
        app(CartService::class)->setQuantity($buyer->pharmacy, $product, 2);
        $checkout = Livewire::actingAs($buyer)->test(Checkout::class)->set('paymentMethod', 'cod')->assertSee('20.00 XTS');

        app(CatalogService::class)->saveProduct($product, ['name' => 'Price mover', 'sale_price_minor' => 1250], null);

        // The stale tab submits: no order, the difference is shown.
        $checkout->call('placeOrder')->assertHasNoErrors()->assertSee('Some items changed since you last reviewed your cart')->assertSee('the price changed from')->assertSee('10.00 XTS')->assertSee('12.50 XTS');
        $this->assertSame(0, Order::count());
        try {
            app(CheckoutService::class)->place($buyer->fresh(), 'cod', (string) Str::uuid());
            $this->fail('placed at an unreviewed price');
        } catch (CheckoutChangedException $e) {
            $this->assertSame(['price', 1000, 1250], [$e->changes[0]['type'], $e->changes[0]['old_minor'], $e->changes[0]['new_minor']]);
        }
        // The cart page shows the same warning.
        Livewire::actingAs($buyer)->test(CartPage::class)->assertSee('the price changed from');

        // After the buyer accepts the change the order goes through at the new price.
        $checkout->call('acceptChanges')->assertDontSee('the price changed from')->call('placeOrder');
        $order = Order::sole();
        $this->assertSame(1250, $order->items()->sole()->unit_price_minor);
        $checkout->assertRedirect('/orders/'.$order->id);
    }

    public function test_changed_stock_and_withdrawn_products_are_surfaced_before_confirmation(): void
    {
        $this->enablePayments();
        $buyer = $this->pharmacyUser();
        $scarce = $this->product(1000, 10, ['name' => 'Scarce item']);
        $withdrawn = $this->product(1000, 10, ['name' => 'Withdrawn item']);
        app(CartService::class)->setQuantity($buyer->pharmacy, $scarce, 8);
        app(CartService::class)->setQuantity($buyer->pharmacy, $withdrawn, 1);
        $checkout = Livewire::actingAs($buyer)->test(Checkout::class)->set('paymentMethod', 'cod');

        // Another pharmacy buys most of the stock; staff unpublish the other product.
        $this->placeOrder($this->pharmacyUser(), [$scarce->id => 7]);
        app(CatalogService::class)->saveProduct($withdrawn, ['name' => 'Withdrawn item', 'is_active' => false], null);

        $checkout->call('placeOrder')->assertSee('you asked for 8 but only 3 is available')->assertSee('no longer available');
        $this->assertSame(1, Order::count());
        $checkout->call('acceptChanges');
        $this->assertSame([$scarce->id => 3], app(CartService::class)->quantities($buyer->pharmacy));
        $checkout->call('placeOrder');
        $this->assertSame(3, Order::latest('id')->first()->items()->sole()->quantity);
        $this->assertSame(0, $scarce->availableQuantity());
    }

    public function test_repeated_submission_creates_one_order(): void
    {
        $this->enablePayments();
        $buyer = $this->pharmacyUser();
        $product = $this->product(1000, 20);
        app(CartService::class)->setQuantity($buyer->pharmacy, $product, 2);
        $checkout = Livewire::actingAs($buyer)->test(Checkout::class)->set('paymentMethod', 'cod');
        $key = $checkout->get('idempotencyKey');
        $checkout->call('placeOrder');
        $order = Order::sole();

        // Double click / retried request with the same key: the same order comes back, stock is reserved once.
        $again = app(CheckoutService::class)->place($buyer->fresh(), 'cod', $key);
        $this->assertSame($order->id, $again->id);
        $this->assertSame(1, Order::count());
        $this->assertSame(18, $product->availableQuantity());
        // The key cannot be tampered with from the browser.
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $checkout->set('idempotencyKey', (string) Str::uuid());
    }

    public function test_disabled_payment_methods_cannot_be_submitted_even_from_a_stale_tab(): void
    {
        $this->enablePayments(bank: true, cod: true);
        $admin = $this->staff('admin');
        $buyer = $this->pharmacyUser();
        $product = $this->product(1000, 20);
        app(CartService::class)->setQuantity($buyer->pharmacy, $product, 2);
        $stale = Livewire::actingAs($buyer)->test(Checkout::class)->assertSee('Bank transfer')->assertSee('Cash on delivery')->set('paymentMethod', 'cod');

        // The administrator hides cash on delivery while the tab is open.
        $this->actingAs($admin)->put('/staff/settings/payment', ['bank_transfer_enabled' => '1', 'cod_enabled' => '0', 'bank' => ['beneficiary_name' => 'Test Co', 'bank_name' => 'Test Bank', 'account_number' => '0001234']])->assertSessionHasNoErrors();
        $this->actingAs($buyer);
        try {
            app(CheckoutService::class)->place($buyer->fresh(), 'cod', (string) Str::uuid());
            $this->fail('a hidden payment method was accepted');
        } catch (BusinessRuleException $e) {
            $this->assertSame('payment_method_unavailable', $e->reasonCode);
        }
        $stale->call('placeOrder')->assertHasErrors('paymentMethod');
        $this->assertSame(0, Order::count());
        Livewire::actingAs($buyer)->test(Checkout::class)->assertSee('Bank transfer')->assertDontSee('Pay in cash when the order is delivered.');

        // Both hidden: the cart is kept and the page explains why checkout is unavailable.
        $this->actingAs($admin)->put('/staff/settings/payment', ['bank_transfer_enabled' => '0', 'cod_enabled' => '0', 'bank' => ['beneficiary_name' => 'Test Co', 'bank_name' => 'Test Bank', 'account_number' => '0001234']])->assertSessionHasNoErrors();
        Livewire::actingAs($buyer)->test(Checkout::class)->assertSee('Checkout is temporarily unavailable because no payment method is enabled')->call('placeOrder')->assertHasErrors('paymentMethod');
        $this->assertSame(0, Order::count());
        $this->assertSame([$product->id => 2], app(CartService::class)->quantities($buyer->pharmacy));
    }

    public function test_bank_transfer_needs_complete_details_and_orders_keep_their_bank_snapshot(): void
    {
        $admin = $this->staff('admin');
        $this->actingAs($admin)->from('/staff/settings/payment')->put('/staff/settings/payment', ['bank_transfer_enabled' => '1', 'bank' => ['beneficiary_name' => 'Only a name']])->assertSessionHasErrors('bank_transfer_enabled');
        $this->assertSame([], app(Settings::class)->enabledPaymentMethods());
        $this->actingAs($admin)->put('/staff/settings/payment', ['bank_transfer_enabled' => '1', 'bank' => ['beneficiary_name' => 'First Co', 'bank_name' => 'First Bank', 'account_number' => '111-AAA', 'iban' => 'xx00 firs 0000 0000 1111', 'swift' => 'firsxx00', 'instructions' => 'Quote the order']])->assertSessionHasNoErrors();
        $this->assertSame(['bank_transfer'], app(Settings::class)->enabledPaymentMethods());
        $this->assertSame('XX00FIRS000000001111', app(Settings::class)->get('payment')['bank']['iban']);

        $buyer = $this->pharmacyUser();
        $product = $this->product(1000, 20);
        app(CartService::class)->setQuantity($buyer->pharmacy, $product, 1);
        // Bank details and amount are shown as soon as the method is selected, before the order exists.
        Livewire::actingAs($buyer)->test(Checkout::class)->assertSee('111-AAA')->assertSee('First Bank')->assertSee('40.25 XTS');
        $order = $this->placeOrder($buyer, [$product->id => 1], 'bank_transfer');
        $this->actingAs($buyer)->get('/orders/'.$order->id)->assertSee('111-AAA')->assertSee($order->reference)->assertSee('40.25 XTS')->assertSee('data-copy="'.$order->reference.'"', false);

        // The company changes its account: the old order still shows what it was told to pay to.
        $this->actingAs($admin)->put('/staff/settings/payment', ['bank_transfer_enabled' => '1', 'cod_enabled' => '1', 'bank' => ['beneficiary_name' => 'Second Co', 'bank_name' => 'Second Bank', 'account_number' => '222-BBB']])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->get('/orders/'.$order->id)->assertSee('111-AAA')->assertDontSee('222-BBB');
        $newer = $this->placeOrder($buyer, [$product->id => 1], 'bank_transfer');
        $this->actingAs($buyer)->get('/orders/'.$newer->id)->assertSee('222-BBB')->assertDontSee('111-AAA');
        $this->assertSame('bank_transfer', $order->fresh()->payment_method->value);
        // Every settings change is audited with before and after values.
        $logs = AuditLog::where('action', 'settings.payment.updated')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['111-AAA', '222-BBB'], [$logs[1]->before['bank']['account_number'], $logs[1]->after['bank']['account_number']]);
        $this->assertSame($admin->id, $logs[1]->actor_id);
    }

    public function test_cart_is_persistent_per_pharmacy_and_validates_quantities(): void
    {
        $buyer = $this->pharmacyUser();
        $other = $this->pharmacyUser();
        $product = $this->product(1000, 20);
        $cart = Livewire::actingAs($buyer)->test(CartPage::class)->assertSee('Your cart is empty');
        Livewire::actingAs($buyer)->test(Catalog::class)->call('step', $product->id, 1)->call('step', $product->id, 1)->call('setQuantity', $product->id, '7')->call('setQuantity', $product->id, '-3')->assertHasErrors('qty.'.$product->id)->call('setQuantity', $product->id, 'abc')->assertHasErrors('qty.'.$product->id);
        $this->assertSame([$product->id => 7], app(CartService::class)->quantities($buyer->pharmacy));
        // Stored in the database: a new session (new component, fresh user object) sees the same cart.
        Livewire::actingAs($buyer->fresh())->test(CartPage::class)->assertSee($product->name)->assertSee('70.00 XTS')->call('remove', $product->id)->assertSee('Your cart is empty');
        $this->assertSame([], app(CartService::class)->quantities($other->pharmacy));
        // Empty cart cannot be checked out.
        $this->enablePayments();
        $this->expectException(BusinessRuleException::class);
        app(CheckoutService::class)->place($buyer->fresh(), 'cod', (string) Str::uuid());
    }
}
