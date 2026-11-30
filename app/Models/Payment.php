<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['status' => 'posted'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'received_on' => 'date',
            'reversed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Pharmacy, $this> */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Portion of this payment not applied to an invoice and not refunded. */
    public function unappliedMinor(): int
    {
        if ($this->status !== 'posted') {
            return 0;
        }

        return $this->amount_minor
            - (int) $this->allocations()->whereNull('reversed_at')->sum('amount_minor')
            - (int) $this->refunds()->sum('amount_minor');
    }
}
