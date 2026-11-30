<?php

namespace App\Models;

use App\Enums\StaffRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['type' => 'pharmacy', 'locale' => 'ar', 'is_active' => true];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'staff_role' => StaffRole::class,
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    /** @return BelongsTo<Pharmacy, $this> */
    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    public function isStaff(): bool
    {
        return $this->type === 'staff';
    }

    public function isPharmacy(): bool
    {
        return $this->type === 'pharmacy';
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isStaff() && $this->is_active && $this->staff_role !== null
            && in_array($permission, $this->staff_role->permissions(), true);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Trade pricing, cart and checkout need an active pharmacy and a verified email. */
    public function canShop(): bool
    {
        return $this->isPharmacy() && $this->is_active && $this->hasVerifiedEmail()
            && $this->pharmacy !== null && $this->pharmacy->isActive();
    }
}
