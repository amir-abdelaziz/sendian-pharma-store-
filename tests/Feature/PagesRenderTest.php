<?php

namespace Tests\Feature;

use App\Models\FinanceItem;
use App\Models\Import;
use App\Models\InventoryBatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Pharmacy;
use App\Models\Product;
use App\Models\TransferSubmission;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every screen renders, in both languages, against the demo data set. */
class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_screen_renders_in_arabic_and_english(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('email', 'admin@sendian.test')->first();
        $buyer = User::where('email', 'nakheel@pharmacy.test')->first();
        $order = Order::where('pharmacy_id', $buyer->pharmacy_id)->first();
        $invoice = Invoice::where('pharmacy_id', $buyer->pharmacy_id)->first();

        $public = ['/', '/login', '/register', '/forgot-password', '/reset-password/abc?email=a@b.test'];
        $pharmacy = ['/account/status', '/account/profile', '/catalog', '/catalog?q=0001234567890', '/catalog/'.Product::first()->id, '/cart', '/checkout', '/orders', '/orders/'.$order->id, '/invoices', '/invoices/'.$invoice->id, '/statement'];
        $staff = ['/staff', '/staff/notifications', '/staff/security', '/staff/pharmacies', '/staff/pharmacies?status=pending_review', '/staff/pharmacies/'.Pharmacy::first()->id,
            '/staff/products', '/staff/products/create', '/staff/products/'.Product::first()->id, '/staff/catalog/categories', '/staff/catalog/manufacturers', '/staff/catalog/agents', '/staff/imports',
            '/staff/inventory', '/staff/inventory?view=low', '/staff/inventory?view=expiring', '/staff/inventory?view=expired', '/staff/inventory?view=quarantined', '/staff/inventory/receive', '/staff/inventory/movements', '/staff/inventory/'.InventoryBatch::first()->id,
            '/staff/orders', '/staff/orders?fulfillment=in_progress&attention=1', '/staff/orders/'.$order->id, '/staff/invoices/'.$invoice->id, '/staff/transfers', '/staff/transfers/'.TransferSubmission::first()->id, '/staff/cod', '/staff/cod?show=all',
            '/staff/receivables', '/staff/receivables/'.$buyer->pharmacy_id, '/staff/finance-items', '/staff/finance-items?status=resolved', '/staff/exports', '/staff/settings/payment', '/staff/audit', '/staff/team'];

        foreach (['ar', 'en'] as $locale) {
            foreach ($public as $url) {
                $this->withSession(['locale' => $locale])->get($url)->assertOk()->assertSee('dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"', false);
            }
            foreach ($pharmacy as $url) {
                $this->actingAs($buyer)->withSession(['locale' => $locale])->get($url)->assertOk();
            }
            foreach ($staff as $url) {
                $this->actingAs($admin)->withSession(['locale' => $locale])->get($url)->assertOk();
            }
            auth()->logout();
        }
        $this->assertSame(0, FinanceItem::count() + Import::count());
    }

    public function test_health_endpoint_reports_database_state(): void
    {
        $this->get('/health')->assertOk()->assertJsonPath('checks.database', 'ok');
        $this->get('/up')->assertOk();
    }
}
