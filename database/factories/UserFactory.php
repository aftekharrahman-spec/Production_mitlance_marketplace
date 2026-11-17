<?php

namespace Database\Factories;

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => Str::lower(Str::replace('.', '', fake()->unique()->userName())).fake()->numberBetween(10, 999),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'country_code' => fake()->countryCode(),
            'timezone' => 'UTC',
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function buyer(): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(Role::Buyer->value));
    }

    public function seller(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->assignRole(Role::Buyer->value, Role::Seller->value);
            $user->forceFill(['active_mode' => AccountMode::Seller])->save();
        });
    }

    public function staff(Role $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            $user->forceFill(['is_staff' => true])->save();
            $user->assignRole($role->value);
        });
    }

    public function suspended(): static
    {
        return $this->afterCreating(fn (User $user) => $user->forceFill(['status' => UserStatus::Suspended])->save());
    }
}
