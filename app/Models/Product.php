<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/** @property int|string|null $available_quantity Saleable stock, when loaded with the withAvailability() scope. */
class Product extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['is_active' => false];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
            'original_price_minor' => 'integer',
            'sale_price_minor' => 'integer',
            'cost_price_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Manufacturer, $this> */
    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<InventoryBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasOne<ProductImage, $this> */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    /** Products a pharmacy can see and buy. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNull('archived_at');
    }

    /** Adds `available_quantity`: saleable stock (not expired, not quarantined, not reserved). */
    public function scopeWithAvailability(Builder $query): Builder
    {
        return $query->addSelect(['available_quantity' => InventoryBatch::query()
            ->selectRaw('COALESCE(SUM(quantity_on_hand - quantity_reserved), 0)')
            ->whereColumn('product_id', 'products.id')
            ->saleable()]);
    }

    public function availableQuantity(): int
    {
        return (int) $this->batches()->saleable()->sum(DB::raw('quantity_on_hand - quantity_reserved'));
    }
}
