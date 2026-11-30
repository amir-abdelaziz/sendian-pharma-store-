<?php

namespace App\Models;

use App\Enums\PharmacyStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Pharmacy extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['status' => 'pending_review'];

    protected function casts(): array
    {
        return [
            'status' => PharmacyStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<PharmacyDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PharmacyDocument::class);
    }

    /** @return HasMany<PharmacyStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(PharmacyStatusChange::class);
    }

    /** @return HasMany<PharmacyNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(PharmacyNote::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasOne<Cart, $this> */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function isActive(): bool
    {
        return $this->status === PharmacyStatus::Active;
    }

    /** Latest version of each document type, keyed by type value. */
    public function currentDocuments(): Collection
    {
        return $this->documents->sortByDesc('version')->unique(fn (PharmacyDocument $d) => $d->type->value)->keyBy(fn (PharmacyDocument $d) => $d->type->value);
    }

    /** @return array<string, string|null> */
    public function shippingSnapshot(): array
    {
        return [
            'pharmacy_name' => $this->name,
            'contact_name' => $this->contact_name,
            'phone' => $this->phone,
            'address_line' => $this->address_line,
            'city' => $this->city,
            'area' => $this->area,
            'delivery_notes' => $this->delivery_notes,
        ];
    }
}
