<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }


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
