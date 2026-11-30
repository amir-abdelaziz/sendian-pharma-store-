<?php

namespace Tests;

use App\Enums\PharmacyStatus;
use App\Enums\StaffRole;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Order;
use App\Models\Pharmacy;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\CatalogService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    protected function staff(StaffRole|string $role = StaffRole::Admin): User
    {
        return User::factory()->staff(is_string($role) ? StaffRole::from($role) : $role)->create();
    }

    protected function pharmacyUser(PharmacyStatus $status = PharmacyStatus::Active, bool $verified = true, ?string $name = null): User
    {
        $pharmacy = Pharmacy::create([
            'name' => $name ?? 'Test Pharmacy '.Str::random(5), 'phone' => '+000 555 0100', 'contact_name' => 'Tester',
            'address_line' => '1 Example Street', 'city' => 'Testville', 'status' => $status,
        ]);

        return User::factory()->forPharmacy($pharmacy)->create(['email_verified_at' => $verified ? now() : null]);
    }

    protected function product(int $saleMinor = 1000, ?int $stock = null, array $attributes = [], string $expiry = '+1 year'): Product
    {
        $catalog = app(CatalogService::class);
        $product = $catalog->saveProduct(null, $attributes + [
            'name' => 'Product '.Str::random(6), 'barcode' => (string) random_int(1000000000000, 9999999999999), 'unit' => 'Box',
            'manufacturer_id' => $catalog->findOrCreateReference(Manufacturer::class, 'Test Maker')->id,
            'category_id' => $catalog->findOrCreateReference(Category::class, 'General')->id,
            'original_price_minor' => $saleMinor + 100, 'sale_price_minor' => $saleMinor, 'is_active' => true,
        ], null);
        if ($stock !== null) {
            $this->stock($product, $stock, 'LOT-1', $expiry);
        }

        return $product;
    }

    protected function stock(Product $product, int $quantity, string $batch = 'LOT-1', string $expiry = '+1 year')
    {
        return app(InventoryService::class)->receive($product, $batch, now()->modify($expiry)->toDateString(), $quantity, null, null, 'test');
    }

    protected function enablePayments(bool $bank = true, bool $cod = true): void
    {
        app(Settings::class)->put(Settings::PAYMENT, [
            'bank_transfer_enabled' => $bank, 'cod_enabled' => $cod,
            'bank' => ['beneficiary_name' => 'Test Co', 'bank_name' => 'Test Bank', 'account_number' => '0001234', 'iban' => '', 'swift' => '', 'instructions' => 'Quote the order reference'],
        ]);
    }

    /** @param array<int, int> $lines product id => quantity */
    protected function placeOrder(User $user, array $lines, string $method = 'cod', ?string $key = null): Order
    {
        foreach ($lines as $productId => $quantity) {
            app(CartService::class)->setQuantity($user->pharmacy, Product::findOrFail($productId), $quantity);
        }

        return app(CheckoutService::class)->place($user->fresh(), $method, $key ?? (string) Str::uuid());
    }

    protected function pdf(string $name = 'doc.pdf', int $kb = 20): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n".str_repeat('0', $kb * 1024)."\n%%EOF\n");

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    protected function png(string $name = 'image.png', int $w = 300, int $h = 200): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), 120, 90));
        $path = tempnam(sys_get_temp_dir(), 'png');
        imagepng($im, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
