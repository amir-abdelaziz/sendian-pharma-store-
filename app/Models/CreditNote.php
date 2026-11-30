<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CreditNote extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'issued_on' => 'date',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }


    /** Credit not yet applied to the invoice and not refunded. */
    public function unappliedMinor(): int
    {
        return $this->amount_minor
            - (int) $this->allocations()->whereNull('reversed_at')->sum('amount_minor')
            - (int) $this->refunds()->sum('amount_minor');
    }
}
