<?php

declare(strict_types=1);

namespace Database\Factories\Auth;

use App\Models\AdminUser;
use App\Models\Auth\AdminUserLoginEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminUserLoginEvent>
 */
class AdminUserLoginEventFactory extends Factory
{
    /**
     * Define default admin-login audit data without implementing login recording.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'admin_user_id' => AdminUser::factory(),
            'ip_address' => fake()->ipv6(),
            'user_agent' => fake()->userAgent(),
            'logged_in_at' => now(),
        ];
    }
}
