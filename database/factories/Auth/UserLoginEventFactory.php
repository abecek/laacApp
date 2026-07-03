<?php

declare(strict_types=1);

namespace Database\Factories\Auth;

use App\Models\Auth\UserLoginEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserLoginEvent>
 */
class UserLoginEventFactory extends Factory
{
    /**
     * Define default public-login audit data without implementing login recording.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ip_address' => fake()->ipv6(),
            'user_agent' => fake()->userAgent(),
            'logged_in_at' => now(),
        ];
    }
}
