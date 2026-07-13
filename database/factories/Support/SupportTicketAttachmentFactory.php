<?php

declare(strict_types=1);

namespace Database\Factories\Support;

use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicketAttachment>
 */
class SupportTicketAttachmentFactory extends Factory
{
    /**
     * Define attachment metadata that points at a support storage path.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'support_ticket_id' => SupportTicket::factory(),
            'support_ticket_message_id' => SupportTicketMessage::factory(),
            'uploaded_by_public_user_id' => User::factory(),
            'path' => 'support/attachments/'.fake()->uuid().'.png',
            'original_name' => 'screenshot.png',
            'mime_type' => 'image/png',
            'size_bytes' => 123456,
            'retention_removed_at' => null,
            'retention_mode' => null,
            'archived_path' => null,
        ];
    }
}
