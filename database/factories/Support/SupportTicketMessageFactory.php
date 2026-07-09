<?php

declare(strict_types=1);

namespace Database\Factories\Support;

use App\Domain\Support\SupportMessageAuthorType;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicketMessage>
 */
class SupportTicketMessageFactory extends Factory
{
    /**
     * Define a basic public-authored ticket message.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'support_ticket_id' => SupportTicket::factory(),
            'author_type' => SupportMessageAuthorType::PublicUser,
            'author_public_user_id' => User::factory(),
            'author_admin_user_id' => null,
            'body' => fake()->paragraph(),
            'is_internal_note' => false,
        ];
    }
}
