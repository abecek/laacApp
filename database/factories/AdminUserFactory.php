<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<AdminUser>
 */
class AdminUserFactory extends Factory
{
    /**
     * The current password being reused by the factory.
     */
    protected static ?string $password;

    /**
     * Define default admin identity attributes for tests and local seeders.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nickname' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => AdminUserStatus::Active,
            'remember_token' => Str::random(10),
            'two_factor_enabled_at' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
        ];
    }

    /**
     * Mark the admin identity as disabled for authorization-state tests.
     */
    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AdminUserStatus::Disabled,
        ]);
    }
}
