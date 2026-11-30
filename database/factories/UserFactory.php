<?php

namespace Database\Factories;

use App\Enums\StaffRole;
use App\Models\Pharmacy;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'Password-12345',
            'remember_token' => Str::random(10),
            'type' => 'pharmacy',
            'locale' => 'en',
        ];
    }

    public function staff(StaffRole $role = StaffRole::Admin): static
    {
        return $this->state(['type' => 'staff', 'staff_role' => $role, 'pharmacy_id' => null]);
    }

    public function forPharmacy(Pharmacy $pharmacy): static
    {
        return $this->state(['type' => 'pharmacy', 'pharmacy_id' => $pharmacy->id]);
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }
}
