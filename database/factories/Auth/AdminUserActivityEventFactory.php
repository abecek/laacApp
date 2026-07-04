<?php

declare(strict_types=1);

namespace Database\Factories\Auth;

use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Auth\AdminUserActivityEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminUserActivityEvent>
 */
class AdminUserActivityEventFactory extends Factory
{
    protected $model = AdminUserActivityEvent::class;

    /**
     * Define safe default admin activity audit data.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_admin_user_id' => AdminUser::factory(),
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'target_type' => 'admin_user',
            'target_id' => AdminUser::factory(),
            'ip_address_hash' => hash('sha256', fake()->ipv6()),
            'user_agent_hash' => hash('sha256', fake()->userAgent()),
            'context' => null,
        ];
    }
}
