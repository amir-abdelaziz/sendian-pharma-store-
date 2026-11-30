<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property int|string|null $settled_minor Sum of active allocations, when loaded with withSum(). */
class Invoice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'seller_snapshot' => 'array',
            'buyer_snapshot' => 'array',
            'lines' => 'array',
            'issued_on' => 'date',
            'subtotal_minor' => 'integer',
            'delivery_fee_minor' => 'integer',
            'adjustment_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Pharmacy, $this> */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class)->whereNull('reversed_at');
    }

    public function settledMinor(): int
    {
        return (int) $this->allocations()->sum('amount_minor');
    }

    public function outstandingMinor(): int
    {
        return max(0, $this->total_minor - $this->settledMinor());
    }
}
