<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Agent;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ReferenceRecord;
use App\Models\User;
use App\Support\Text;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class CatalogService
{
    /** @var array<string, class-string<ReferenceRecord>> */
    public const REFERENCE_MODELS = ['manufacturers' => Manufacturer::class, 'agents' => Agent::class, 'categories' => Category::class];

    public const IMAGE_SIZES = ['sm' => 160, 'md' => 480, 'lg' => 960];

    /** @param class-string<ReferenceRecord> $model */
    public function findOrCreateReference(string $model, string $name): ReferenceRecord
    {
        $clean = Text::clean($name);
        $normalized = Text::normalize($clean);

        return $model::where('name_normalized', $normalized)->first()
            ?? $model::create(['name' => $clean, 'name_normalized' => $normalized]);
    }

    /** @param class-string<ReferenceRecord> $model */
    public function saveReference(string $model, ?ReferenceRecord $record, string $name, bool $active): ReferenceRecord
    {
        $clean = Text::clean($name);
        $normalized = Text::normalize($clean);
        if ($model::where('name_normalized', $normalized)->when($record, fn ($q) => $q->where('id', '!=', $record->getKey()))->exists()) {
            throw new BusinessRuleException(__('A record with this name already exists.'));
        }
        $record ??= new $model;
        $record->fill(['name' => $clean, 'name_normalized' => $normalized, 'is_active' => $active])->save();

        return $record;
    }

    /** @param array<string, mixed> $data validated product fields */
    public function saveProduct(?Product $product, array $data, ?User $actor): Product
    {
        return DB::transaction(function () use ($product, $data, $actor) {
            $before = $product?->only(['name', 'barcode', 'original_price_minor', 'sale_price_minor', 'is_active']);
            $product ??= new Product;
            $data['name'] = Text::clean($data['name']);
            $data['name_search'] = Text::normalize($data['name']);
            $product->fill($data)->save();
            Audit::log($before ? 'product.updated' : 'product.created', $product, $before, $product->only(['name', 'barcode', 'original_price_minor', 'sale_price_minor', 'is_active']), null, $actor?->id);

            return $product;
        });
    }

    public function archive(Product $product, bool $archive, User $actor): void
    {
        $product->update(['archived_at' => $archive ? now() : null, 'is_active' => $archive ? false : $product->is_active]);
        Audit::log($archive ? 'product.archived' : 'product.restored', $product, null, null, null, $actor->id);
    }

    /** Store an uploaded catalog image and generate responsive WebP derivatives. */
    public function addImage(Product $product, UploadedFile $file, ?string $alt): ProductImage
    {
        $disk = Storage::disk($this->disk());
        $manager = new ImageManager(new Driver);
        $base = "products/{$product->id}/".Str::uuid()->toString();
        $image = $manager->decode(file_get_contents($file->getRealPath()));
        $derivatives = [];
        foreach (self::IMAGE_SIZES as $key => $width) {
            $copy = clone $image;
            $encoded = $copy->scaleDown(width: $width)->encodeUsingFileExtension('webp', quality: 82);
            $disk->put("{$base}-{$key}.webp", (string) $encoded);
            $derivatives[$key] = "{$base}-{$key}.webp";
        }
        $original = "{$base}-orig.webp";
        $disk->put($original, (string) (clone $image)->scaleDown(width: 1600)->encodeUsingFileExtension('webp', quality: 88));

        return DB::transaction(function () use ($product, $original, $derivatives, $alt) {
            Product::lockForUpdate()->find($product->id);
            $count = ProductImage::where('product_id', $product->id)->count();

            return ProductImage::create([
                'product_id' => $product->id,
                'path' => $original,
                'derivatives' => $derivatives,
                'alt_text' => $alt,
                'position' => $count,
                'is_primary' => $count === 0,
            ]);
        });
    }

    public function setPrimary(ProductImage $image): void
    {
        DB::transaction(function () use ($image) {
            ProductImage::where('product_id', $image->product_id)->where('is_primary', true)->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });
    }

    /** @param list<int> $orderedIds */
    public function reorderImages(Product $product, array $orderedIds): void
    {
        DB::transaction(function () use ($product, $orderedIds) {
            $ids = ProductImage::where('product_id', $product->id)->orderBy('position')->orderBy('id')->pluck('id')->all();
            $ordered = array_values(array_unique(array_filter(array_map('intval', $orderedIds), fn ($id) => in_array($id, $ids, true))));
            foreach (array_diff($ids, $ordered) as $rest) {
                $ordered[] = $rest;
            }
            foreach ($ordered as $position => $id) {
                ProductImage::whereKey($id)->update(['position' => $position]);
            }
        });
    }

    public function moveImage(ProductImage $image, int $direction): void
    {
        $ids = ProductImage::where('product_id', $image->product_id)->orderBy('position')->orderBy('id')->pluck('id')->all();
        $index = array_search($image->id, $ids, true);
        $target = $index + $direction;
        if ($index === false || $target < 0 || $target >= count($ids)) {
            return;
        }
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        $this->reorderImages($image->product, $ids);
    }

    public function removeImage(ProductImage $image): void
    {
        DB::transaction(function () use ($image) {
            $wasPrimary = $image->is_primary;
            $productId = $image->product_id;
            $paths = array_merge([$image->path], array_values($image->derivatives ?? []));
            $image->delete();
            if ($wasPrimary) {
                ProductImage::where('product_id', $productId)->orderBy('position')->orderBy('id')->first()?->update(['is_primary' => true]);
            }
            $this->reorderImages(Product::findOrFail($productId), []);
            DB::afterCommit(fn () => Storage::disk($this->disk())->delete($paths));
        });
    }

    public function replaceImage(ProductImage $image, UploadedFile $file): ProductImage
    {
        $new = $this->addImage($image->product, $file, $image->alt_text);
        DB::transaction(function () use ($image, $new) {
            $position = $image->position;
            $primary = $image->is_primary;
            $paths = array_merge([$image->path], array_values($image->derivatives ?? []));
            $image->delete();
            $new->update(['position' => $position, 'is_primary' => $primary]);
            DB::afterCommit(fn () => Storage::disk($this->disk())->delete($paths));
        });

        return $new;
    }

    private function disk(): string
    {
        return (string) config('sendian.uploads.catalog_disk');
    }
}
