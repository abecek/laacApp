<?php

declare(strict_types=1);

namespace Database\Factories\Support;

use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    /**
     * Define default support ticket data for application-database tests.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $contactEmail = fake()->safeEmail();

        return [
            'public_user_id' => User::factory(),
            'public_access_mode' => SupportTicketPublicAccessMode::AccountUser,
            'assigned_admin_user_id' => null,
            'category' => SupportTicketCategoryKey::General,
            'status' => SupportTicketStatus::WaitingAdmin,
            'priority' => null,
            'subject' => fake()->sentence(5),
            'contact_email' => $contactEmail,
            'contact_email_hash' => hash('sha256', strtolower($contactEmail)),
            'game_position_x' => null,
            'game_position_y' => null,
            'game_position_z' => null,
            'closed_at' => null,
            'last_public_reply_at' => now(),
            'last_admin_reply_at' => null,
            'last_activity_at' => now(),
        ];
    }

    /**
     * Create a guest ticket without an authenticated public-user link.
     */
    public function guest(): static
    {
        return $this->state(fn (): array => ['public_user_id' => null]);
    }

    /**
     * Assign the ticket to one admin for workflow tests.
     */
    public function assigned(): static
    {
        return $this->state(fn (): array => ['assigned_admin_user_id' => AdminUser::factory()]);
    }
}
