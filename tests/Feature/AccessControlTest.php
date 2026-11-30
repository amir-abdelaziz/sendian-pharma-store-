<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Enums\PharmacyStatus;
use App\Models\InventoryBatch;
use App\Models\PharmacyDocument;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function document(User $user): PharmacyDocument
    {
        Storage::disk('local')->put($path = 'pharmacies/'.$user->pharmacy_id.'/documents/'.uniqid().'.pdf', '%PDF-1.4 secret '.$user->email);

        return PharmacyDocument::create(['pharmacy_id' => $user->pharmacy_id, 'type' => DocumentType::PharmacyLicense, 'version' => 1, 'path' => $path, 'original_name' => 'license.pdf', 'mime' => 'application/pdf', 'size' => 10, 'sha256' => str_repeat('a', 64)]);
    }

    public function test_two_pharmacies_are_isolated_across_records_and_files(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 50);
        $a = $this->pharmacyUser(name: 'Pharmacy A');
        $b = $this->pharmacyUser(name: 'Pharmacy B');
        $staffOrders = $this->staff('orders');
        $finance = $this->staff('finance');

        $orderA = $this->placeOrder($a, [$product->id => 2], 'bank_transfer');
        $submission = app(PaymentService::class)->submitTransfer($orderA, $a, 'TRF-A-1', $orderA->total_minor, $this->pdf('receipt.pdf'));
        app(PaymentService::class)->acceptTransfer($submission, $orderA->total_minor, 'TRF-A-1', now()->toDateString(), $finance);
        $orders = app(OrderService::class);
        $orders->confirm($orderA, $staffOrders);
        $orders->startPreparing($orderA, $staffOrders);
        $orders->dispatch($orderA, $staffOrders);
        $invoiceA = $orderA->fresh()->invoice;
        $docA = $this->document($a);
        $this->placeOrder($b, [$product->id => 1]);

        // A reaches its own records…
        foreach (["/orders/{$orderA->id}", "/invoices/{$invoiceA->id}", "/account/documents/{$docA->id}", "/receipts/{$submission->id}"] as $url) {
            $this->actingAs($a)->get($url)->assertOk();
        }
        // …B is refused on every one of them, for views, downloads and mutations.
        foreach (["/orders/{$orderA->id}", "/invoices/{$invoiceA->id}", "/account/documents/{$docA->id}", "/receipts/{$submission->id}"] as $url) {
            $this->actingAs($b)->get($url)->assertForbidden();
        }
        $this->actingAs($b)->post("/orders/{$orderA->id}/transfer", ['reference' => 'X'])->assertForbidden();
        $this->actingAs($b)->post("/orders/{$orderA->id}/cancel")->assertForbidden();
        // Lists and balances only ever contain the signed-in pharmacy's rows.
        $this->actingAs($b)->get('/orders')->assertOk()->assertDontSee($orderA->reference);
        $this->actingAs($b)->get('/invoices')->assertOk()->assertDontSee($invoiceA->number);
        $this->actingAs($b)->get('/statement')->assertOk()->assertDontSee($invoiceA->number)->assertDontSee('TRF-A-1');
        $this->actingAs($a)->get('/statement')->assertOk()->assertSee($invoiceA->number)->assertSee('TRF-A-1');
        // Private files are never web-reachable through the public disk.
        $this->assertSame([], Storage::disk('public')->allFiles());
        // Pharmacy accounts cannot enter the staff portal at all.
        foreach (['/staff', '/staff/orders', '/staff/pharmacies', "/staff/documents/{$docA->id}", "/staff/receipts/{$submission->id}", '/staff/exports/download?report=balances&format=csv'] as $url) {
            $this->actingAs($a)->get($url)->assertRedirect('/account');
        }
        // Guests are sent to sign in.
        $this->app['auth']->logout();
        foreach (["/orders/{$orderA->id}", "/receipts/{$submission->id}", '/staff', '/catalog'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_staff_without_the_relevant_permission_cannot_review_post_payments_or_change_stock(): void
    {
        $this->enablePayments();
        $product = $this->product(1000, 50);
        $buyer = $this->pharmacyUser();
        $pending = $this->pharmacyUser(PharmacyStatus::PendingReview);
        $order = $this->placeOrder($buyer, [$product->id => 2], 'bank_transfer');
        $submission = app(PaymentService::class)->submitTransfer($order, $buyer, 'TRF-1', null, $this->pdf());
        $doc = $this->document($pending);
        $batch = InventoryBatch::first();
        [$admin, $reviewer, $inventory, $ordersOp, $finance] = [$this->staff('admin'), $this->staff('reviewer'), $this->staff('inventory'), $this->staff('orders'), $this->staff('finance')];

        $approve = fn (User $u) => $this->actingAs($u)->post("/staff/pharmacies/{$pending->pharmacy_id}/status", ['to' => 'active']);
        $accept = fn (User $u) => $this->actingAs($u)->post("/staff/transfers/{$submission->id}", ['decision' => 'accept', 'amount' => '10.00', 'reference' => 'TRF-1', 'received_on' => now()->toDateString()]);
        $adjust = fn (User $u) => $this->actingAs($u)->put("/staff/inventory/{$batch->id}", ['action' => 'adjust', 'quantity' => 1, 'reason' => 'x']);

        foreach ([$inventory, $ordersOp, $finance] as $u) {
            $approve($u)->assertForbidden();
            $this->actingAs($u)->get("/staff/documents/{$doc->id}")->assertForbidden();
        }
        foreach ([$reviewer, $inventory, $ordersOp] as $u) {
            $accept($u)->assertForbidden();
            $this->actingAs($u)->post("/staff/cod/{$order->id}", [])->assertForbidden();
            $this->actingAs($u)->post('/staff/refunds', [])->assertForbidden();
            $this->actingAs($u)->get('/staff/exports/download?report=balances&format=csv')->assertForbidden();
        }
        foreach ([$reviewer, $ordersOp, $finance] as $u) {
            $adjust($u)->assertForbidden();
            $this->actingAs($u)->post('/staff/inventory', [])->assertForbidden();
            $this->actingAs($u)->post('/staff/products', [])->assertForbidden();
            $this->actingAs($u)->post('/staff/imports', [])->assertForbidden();
        }
        foreach ([$reviewer, $inventory, $finance] as $u) {
            $this->actingAs($u)->post("/staff/orders/{$order->id}/status", ['to' => 'confirmed'])->assertForbidden();
        }
        foreach ([$reviewer, $inventory, $ordersOp, $finance] as $u) {
            $this->actingAs($u)->put('/staff/settings/payment', [])->assertForbidden();
            $this->actingAs($u)->get('/staff/audit')->assertForbidden();
            $this->actingAs($u)->post('/staff/team', [])->assertForbidden();
        }
        $this->actingAs($reviewer)->get("/staff/receipts/{$submission->id}")->assertForbidden();
        $this->actingAs($ordersOp)->get("/staff/transfers/{$submission->id}")->assertForbidden();
        $this->actingAs($reviewer)->get("/staff/orders/{$order->id}")->assertForbidden();

        // Nothing changed while every unauthorised attempt was refused.
        $this->assertSame(PharmacyStatus::PendingReview, $pending->pharmacy->fresh()->status);
        $this->assertSame('submitted', $submission->fresh()->status);
        $this->assertSame(50, $batch->fresh()->quantity_on_hand);
        $this->assertSame('placed', $order->fresh()->fulfillment_status->value);

        // The right role succeeds.
        $approve($reviewer)->assertSessionHasNoErrors()->assertRedirect();
        $adjust($inventory)->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($finance)->get("/staff/receipts/{$submission->id}")->assertOk();
        $this->assertSame(PharmacyStatus::Active, $pending->pharmacy->fresh()->status);
        $this->actingAs($admin)->get('/staff/audit')->assertOk();
    }

    public function test_two_factor_is_enforced_for_staff_when_required_and_login_needs_the_code(): void
    {
        config(['sendian.staff.require_two_factor' => true]);
        $admin = $this->staff('admin');
        $this->actingAs($admin)->get('/staff')->assertRedirect('/staff/security');
        $this->actingAs($admin)->get('/staff/orders')->assertRedirect('/staff/security');

        $page = $this->actingAs($admin)->get('/staff/security')->assertOk();
        $secret = session('two_factor.pending_secret');
        $this->assertNotEmpty($secret);
        $totp = new Google2FA;
        $this->actingAs($admin)->post('/staff/security', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/staff/security', ['code' => $totp->getCurrentOtp($secret)])->assertRedirect('/staff/security');
        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactorEnabled());
        $this->assertStringNotContainsString($secret, (string) $admin->getRawOriginal('two_factor_secret'), 'secret is encrypted at rest');
        $this->actingAs($admin)->get('/staff')->assertOk();
        $this->app['auth']->logout();
        session()->flush();

        // Password alone no longer signs in.
        $this->post('/login', ['email' => $admin->email, 'password' => 'Password-12345'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => $totp->getCurrentOtp($secret)])->assertRedirect('/staff');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_first_admin_bootstrap_requires_a_real_password_and_there_is_no_default_account(): void
    {
        $this->assertSame(0, User::count());
        putenv('SENDIAN_ADMIN_PASSWORD=short');
        $this->artisan('sendian:create-admin', ['email' => 'root@sendian.test'])->assertExitCode(1);
        $this->assertSame(0, User::count());
        putenv('SENDIAN_ADMIN_PASSWORD=Long-enough-pass-2026');
        $this->artisan('sendian:create-admin', ['email' => 'root@sendian.test'])->assertExitCode(0);
        putenv('SENDIAN_ADMIN_PASSWORD');
        $admin = User::sole();
        $this->assertTrue($admin->hasPermission('settings.manage'));
        $this->post('/login', ['email' => 'root@sendian.test', 'password' => 'Long-enough-pass-2026'])->assertRedirect('/staff');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->pharmacyUser();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        // Locked out: even the right password is refused until the window passes.
        $this->post('/login', ['email' => $user->email, 'password' => 'Password-12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'Password-12345'])->assertRedirect('/account');
        $this->assertAuthenticatedAs($user);
    }
}
