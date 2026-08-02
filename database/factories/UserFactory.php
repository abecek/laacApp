<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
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
            'auth_session_version' => 0,
            'status' => PublicUserStatus::Active,
            'country_code' => fake()->randomElement(['GB', 'PL', 'BR']),
            'gender' => fake()->randomElement(['female', 'male']),
            'phone_country_code' => null,
            'phone_number' => null,
            'phone_e164' => null,
            'tfs_account_id' => null,
            'two_factor_enabled_at' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_verified_timestep' => null,
            'recovery_key_hash' => null,
            'recovery_key_lookup_key_id' => null,
            'recovery_key_lookup_digest' => null,
            'recovery_key_generated_at' => null,
            'recovery_key_last_used_at' => null,
            'recovery_key_revoked_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
            'status' => PublicUserStatus::PendingEmailVerification,
        ]);
    }
}
