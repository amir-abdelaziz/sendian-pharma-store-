<?php

namespace App\Models;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['adjustment_minor' => 0, 'paid_minor' => 0, 'refunded_minor' => 0, 'fulfillment_status' => 'placed', 'payment_status' => 'awaiting_payment', 'return_status' => 'none', 'needs_attention' => false];

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'fulfillment_status' => FulfillmentStatus::class,
            'payment_status' => PaymentStatus::class,
            'shipping_snapshot' => 'array',
            'bank_snapshot' => 'array',
            'needs_attention' => 'boolean',
            'reservation_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'subtotal_minor' => 'integer',
            'delivery_fee_minor' => 'integer',
            'adjustment_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'paid_minor' => 'integer',
            'refunded_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Pharmacy, $this> */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /** @return BelongsTo<User, $this> */
    public function placer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(OrderAllocation::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<TransferSubmission, $this> */
    public function transferSubmissions(): HasMany
    {
        return $this->hasMany(TransferSubmission::class);
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** @return HasMany<OrderReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Amount still owed on this order (never negative). */
    public function balanceMinor(): int
    {
        return max(0, $this->total_minor - $this->paid_minor);
    }

    public function isFullyPaid(): bool
    {
        return $this->paid_minor >= $this->total_minor;
    }

    public function isCancelled(): bool
    {
        return $this->fulfillment_status === FulfillmentStatus::Cancelled;
    }
}
