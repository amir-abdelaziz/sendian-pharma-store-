<?php

namespace Tests\Feature;

use App\Livewire\Catalog;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_images_one_primary_ordering_replacement_and_removal(): void
    {
        $staff = $this->staff('inventory');
        $product = $this->product();
        $this->actingAs($staff)->post("/staff/products/{$product->id}/images", ['images' => [$this->png('a.png'), $this->png('b.png'), $this->png('c.png')], 'alt_text' => 'Front of pack'])->assertSessionHasNoErrors();
        [$a, $b, $c] = $product->images()->get()->all();
        $this->assertSame([0, 1, 2], [$a->position, $b->position, $c->position]);
        $this->assertSame([true, false, false], [$a->is_primary, $b->is_primary, $c->is_primary]);
        foreach (['sm', 'md', 'lg'] as $size) {
            Storage::disk('public')->assertExists($a->derivatives[$size]);
        }
        [$w] = getimagesizefromstring(Storage::disk('public')->get($a->derivatives['sm']));
        $this->assertLessThanOrEqual(160, $w);
        $this->assertStringContainsString('160w', $a->srcset());
        $this->assertSame('Front of pack', $a->alt_text);

        // Explicit ordering (same endpoint the drag-and-drop uses).
        $this->actingAs($staff)->post("/staff/products/{$product->id}/images/order", ['order' => [$c->id, $a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame([$c->id, $a->id, $b->id], $product->images()->pluck('id')->all());
        // Button ordering.
        $this->actingAs($staff)->put("/staff/products/{$product->id}/images/{$b->id}", ['action' => 'up']);
        $this->assertSame([$c->id, $b->id, $a->id], $product->images()->pluck('id')->all());

        // Exactly one primary, also enforced by the database.
        $this->actingAs($staff)->put("/staff/products/{$product->id}/images/{$b->id}", ['action' => 'primary']);
        $this->assertSame([$b->id], ProductImage::where('product_id', $product->id)->where('is_primary', true)->pluck('id')->all());
        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => ProductImage::whereKey($a->id)->update(['is_primary' => true]));
            $this->fail('two primary images were allowed');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(true);
        }

        // Replacement keeps position and primary flag, old files are deleted.
        $oldPaths = array_values($b->derivatives);
        $this->actingAs($staff)->put("/staff/products/{$product->id}/images/{$b->id}", ['action' => 'replace', 'image' => $this->png('new.png')])->assertSessionHasNoErrors();
        $replacement = $product->images()->where('is_primary', true)->sole();
        $this->assertNotSame($b->id, $replacement->id);
        $this->assertSame(1, $replacement->position);
        Storage::disk('public')->assertMissing($oldPaths[0]);

        // Removing the primary promotes the next image and closes the gap.
        $this->actingAs($staff)->delete("/staff/products/{$product->id}/images/{$replacement->id}")->assertSessionHasNoErrors();
        $left = $product->images()->get();
        $this->assertSame([$c->id, $a->id], $left->pluck('id')->all());
        $this->assertSame([0, 1], $left->pluck('position')->all());
        $this->assertTrue($left[0]->is_primary);

        // A non-image is rejected.
        $this->actingAs($staff)->post("/staff/products/{$product->id}/images", ['images' => [$this->pdf('x.png')]])->assertSessionHasErrors('images.0');
        // An image of another product cannot be addressed through this product.
        $other = $this->product();
        $this->actingAs($staff)->delete("/staff/products/{$other->id}/images/{$a->id}")->assertNotFound();
    }

    public function test_barcode_is_text_unique_and_keeps_leading_zeroes(): void
    {
        $staff = $this->staff('inventory');
        $existing = $this->product();
        $form = fn (array $o = []) => $o + ['name' => 'Aspirin 100', 'barcode' => '000123456789', 'unit' => 'Box', 'manufacturer_id' => $existing->manufacturer_id, 'category_id' => $existing->category_id, 'original_price' => '15.00', 'sale_price' => '12.50', 'cost_price' => '8.00', 'is_active' => '1'];
        $this->actingAs($staff)->post('/staff/products', $form())->assertSessionHasNoErrors();
        $product = Product::where('name', 'Aspirin 100')->sole();
        $this->assertSame('000123456789', $product->barcode);
        $this->assertSame('000123456789', \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->value('barcode'));
        $this->assertSame([1500, 1250, 800], [$product->original_price_minor, $product->sale_price_minor, $product->cost_price_minor]);

        // "123456789" (no zeroes) is a different barcode; an exact duplicate is refused.
        $this->actingAs($staff)->post('/staff/products', $form(['name' => 'Other', 'barcode' => '123456789']))->assertSessionHasNoErrors();
        $this->actingAs($staff)->post('/staff/products', $form(['name' => 'Dup']))->assertSessionHasErrors('barcode');
        $this->actingAs($staff)->post('/staff/products', $form(['name' => 'Bad', 'barcode' => '12 34']))->assertSessionHasErrors('barcode');
        $this->actingAs($staff)->post('/staff/products', $form(['name' => 'Bad price', 'barcode' => '777', 'sale_price' => '12.345']))->assertSessionHasErrors('sale_price');

        // Exact barcode search on the storefront finds exactly that product.
        $buyer = $this->pharmacyUser();
        Livewire::actingAs($buyer)->test(Catalog::class)->set('search', '000123456789')->assertSee('Aspirin 100')->assertDontSee('Other')->assertDontSee($existing->name);
        Livewire::actingAs($buyer)->test(Catalog::class)->set('search', 'aspir')->assertSee('Aspirin 100')->assertDontSee($existing->name);
    }

    public function test_catalog_filters_prices_and_what_pharmacies_never_see(): void
    {
        $buyer = $this->pharmacyUser();
        $inStock = $this->product(1250, 5, ['name' => 'In stock item', 'cost_price_minor' => 777, 'original_price_minor' => 1999]);
        $out = $this->product(900, null, ['name' => 'Out of stock item']);
        $hidden = $this->product(900, 5, ['name' => 'Hidden item', 'is_active' => false]);
        $expired = $this->product(900, null, ['name' => 'Only expired stock']);
        $this->stock($expired, 10, 'OLD', '-1 day');

        $page = Livewire::actingAs($buyer)->test(Catalog::class);
        $page->assertSee('In stock item')->assertSee('12.50 XTS')->assertSee('Out of stock item')->assertDontSee('Hidden item')->assertDontSee('19.99')->assertDontSee('7.77');
        $page->set('availability', 'in')->assertSee('In stock item')->assertDontSee('Out of stock item')->assertDontSee('Only expired stock');
        $page->set('availability', 'out')->assertDontSee('In stock item')->assertSee('Out of stock item')->assertSee('Only expired stock');
        $page->set('availability', '')->set('category', (string) $inStock->category_id)->assertSee('In stock item');
        $page->set('category', '999999')->assertSee('No products match your search');

        // Original price is a reference price only when the admin turns it on; cost is never shown.
        app(Settings::class)->put(Settings::CATALOG, ['show_original_price' => true]);
        Livewire::actingAs($buyer)->test(Catalog::class)->assertSee('19.99 XTS')->assertDontSee('7.77');
        $this->actingAs($buyer)->get('/catalog/'.$inStock->id)->assertOk()->assertSee('19.99 XTS')->assertDontSee('7.77');
        $this->actingAs($buyer)->get('/catalog/'.$hidden->id)->assertNotFound();
    }

    public function test_archived_products_keep_their_history_and_changes_do_not_rewrite_past_orders(): void
    {
        $this->enablePayments();
        $staff = $this->staff('inventory');
        $buyer = $this->pharmacyUser();
        $product = $this->product(1000, 10, ['name' => 'Original name']);
        $order = $this->placeOrder($buyer, [$product->id => 2]);

        $this->actingAs($staff)->put("/staff/products/{$product->id}", ['name' => 'Renamed', 'barcode' => $product->barcode, 'unit' => 'Box', 'manufacturer_id' => $product->manufacturer_id, 'category_id' => $product->category_id, 'original_price' => '30.00', 'sale_price' => '25.00', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post("/staff/products/{$product->id}/archive")->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertNotNull($product->archived_at);
        $this->assertFalse($product->is_active);

        $item = $order->items()->sole();
        $this->assertSame(['Original name', 1000, 2000], [$item->product_name, $item->unit_price_minor, $item->line_total_minor]);
        $this->actingAs($buyer)->get('/orders/'.$order->id)->assertOk()->assertSee('Original name')->assertDontSee('Renamed');
        Livewire::actingAs($buyer)->test(Catalog::class)->assertDontSee('Renamed');
        // A product with transactions cannot be hard-deleted behind the application's back either.
        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::transaction(fn () => Product::whereKey($product->id)->delete());
    }
}
