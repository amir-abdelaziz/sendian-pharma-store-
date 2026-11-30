<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['quantity_on_hand' => 0, 'quantity_reserved' => 0];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'quarantined_at' => 'datetime',
            'quantity_on_hand' => 'integer',
            'quantity_reserved' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /** @return HasMany<OrderAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(OrderAllocation::class);
    }

    /** Batches that may be sold today: not expired, not quarantined. */
    public function scopeSaleable(Builder $query): Builder
    {
        return $query->whereNull('quarantined_at')->whereDate('expiry_date', '>', now(config('sendian.timezone'))->toDateString());
    }

    public function isExpired(): bool
    {
        return $this->expiry_date->toDateString() <= now(config('sendian.timezone'))->toDateString();
    }

    public function isSaleable(): bool
    {
        return $this->quarantined_at === null && ! $this->isExpired();
    }

    public function availableQuantity(): int
    {
        return $this->isSaleable() ? $this->quantity_on_hand - $this->quantity_reserved : 0;
    }
}
