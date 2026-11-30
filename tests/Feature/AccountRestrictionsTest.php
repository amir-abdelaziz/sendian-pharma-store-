<?php

namespace Tests\Feature;

use App\Enums\PharmacyStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\CartPage;
use App\Livewire\Catalog;
use App\Livewire\Checkout;
use App\Models\Order;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OnboardingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountRestrictionsTest extends TestCase
{
    use RefreshDatabase;

    public static function restricted(): array
    {
        return [[PharmacyStatus::PendingReview], [PharmacyStatus::ChangesRequested], [PharmacyStatus::Suspended], [PharmacyStatus::Blocked]];
    }

    #[DataProvider('restricted')]
    public function test_non_active_accounts_cannot_see_prices_or_order(PharmacyStatus $status): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 10);
        $user = $this->pharmacyUser($status);

        foreach (['/catalog', '/catalog/'.$product->id, '/cart', '/checkout'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/account/status');
        }
        Livewire::actingAs($user)->test(Catalog::class)->assertForbidden();
        Livewire::actingAs($user)->test(Checkout::class)->assertForbidden();
        try {
            app(CheckoutService::class)->place($user, 'cod', (string) Str::uuid());
            $this->fail('order was placed by a non-active account');
        } catch (BusinessRuleException $e) {
            $this->assertSame('not_eligible', $e->reasonCode);
        }
        $this->assertSame(0, Order::count());
        // Status and historical records stay reachable.
        foreach (['/account/status', '/orders', '/invoices', '/statement', '/account/profile'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    public function test_a_suspension_takes_effect_inside_an_open_session(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 10);
        $user = $this->pharmacyUser();
        $existing = $this->placeOrder($user, [$product->id => 1]);

        // Session open, catalog and checkout components already mounted in the browser.
        $this->actingAs($user)->get('/catalog')->assertOk();
        $catalog = Livewire::actingAs($user)->test(Catalog::class);
        $cart = Livewire::actingAs($user)->test(CartPage::class);
        $catalog->call('setQuantity', $product->id, 2)->assertHasNoErrors();
        $checkout = Livewire::actingAs($user)->test(Checkout::class)->set('paymentMethod', 'cod');

        app(OnboardingService::class)->changeStatus($user->pharmacy, PharmacyStatus::Suspended, 'License expired', null, $this->staff('reviewer'));

        // Same session, next requests (each request re-reads the user from the database).
        $this->actingAs($user->fresh());
        $catalog->call('setQuantity', $product->id, 5)->assertForbidden();
        $cart->call('acceptChanges')->assertForbidden();
        $checkout->call('placeOrder')->assertForbidden();
        $this->actingAs($user->fresh())->get('/checkout')->assertRedirect('/account/status');
        $this->assertSame(1, Order::count());

        // Existing orders remain available to the pharmacy and to staff for handling.
        $this->actingAs($user->fresh())->get('/orders/'.$existing->id)->assertOk();
        $this->actingAs($this->staff('orders'))->post("/staff/orders/{$existing->id}/status", ['to' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $existing->fresh()->fulfillment_status->value);
    }

    public function test_blocking_during_checkout_stops_the_order_even_between_quote_and_submit(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 10);
        $user = $this->pharmacyUser();
        app(CartService::class)->setQuantity($user->pharmacy, $product, 1);
        $stale = $user->fresh()->load('pharmacy'); // user object loaded while still active
        $user->pharmacy->update(['status' => PharmacyStatus::Blocked]);
        $this->expectException(BusinessRuleException::class);
        app(CheckoutService::class)->place($stale, 'cod', (string) Str::uuid());
    }

    public function test_deactivated_user_is_signed_out_on_the_next_request(): void
    {
        $user = $this->pharmacyUser();
        $this->actingAs($user)->get('/account/status')->assertOk();
        $user->update(['is_active' => false]);
        $this->actingAs($user->fresh())->get('/account/status')->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'Password-12345'])->assertSessionHasErrors('email');
    }
}
