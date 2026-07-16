<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Auth\UserRecoveryKeyEmailChange;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ReportRecoveryKeyEmailChangeNotRequested
{
    public function __construct(
        private DatabaseManager $database,
    ) {}

    /**
     * Create the security support ticket only after the old mailbox owner confirms the report.
     *
     * @throws Throwable
     */
    public function report(UserRecoveryKeyEmailChange $emailChange): SupportTicket
    {
        $supportTicketId = $emailChange->getAttribute('support_ticket_id');

        if ($supportTicketId !== null) {
            /** @var SupportTicket $ticket */
            $ticket = SupportTicket::query()->findOrFail($supportTicketId);

            return $ticket;
        }

        /** @var SupportTicket $ticket */
        $ticket = $this->database->connection('app')->transaction(
            function () use ($emailChange): SupportTicket {
                /** @var User $user */
                $user = $emailChange->user()->firstOrFail();
                /** @var Carbon $reportedAt */
                $reportedAt = now();

                $ticket = SupportTicket::query()->create([
                    'public_user_id' => $user->getKey(),
                    'public_access_mode' => SupportTicketPublicAccessMode::ExternalSecurityReporter,
                    'assigned_admin_user_id' => null,
                    'category' => SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity,
                    'status' => SupportTicketStatus::WaitingAdmin,
                    'priority' => null,
                    'subject' => 'Recovery key email change was not requested by account owner',
                    'contact_email' => $emailChange->old_email,
                    'contact_email_hash' => hash('sha256', strtolower((string) $emailChange->old_email)),
                    'game_position_x' => null,
                    'game_position_y' => null,
                    'game_position_z' => null,
                    'last_public_reply_at' => $reportedAt,
                    'last_admin_reply_at' => null,
                    'last_activity_at' => $reportedAt,
                ]);

                SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->getKey(),
                    'author_type' => SupportMessageAuthorType::ExternalSecurityReporter,
                    'author_public_user_id' => null,
                    'author_admin_user_id' => null,
                    'body' => $this->messageBody($emailChange, $user),
                    'is_internal_note' => false,
                ]);

                $emailChange->forceFill([
                    'support_ticket_id' => $ticket->getKey(),
                    'reported_at' => $reportedAt,
                ])->save();

                return $ticket->load(['firstMessage', 'publicUser']);
            }
        );

        return $ticket;
    }

    /**
     * Build a support-safe message without storing recovery-key material or URL tokens.
     */
    private function messageBody(UserRecoveryKeyEmailChange $emailChange, User $user): string
    {
        return implode("\n", [
            'The previous mailbox owner reports that they did not request this recovery-key email change.',
            'Recovery key email change ID: '.$emailChange->getKey(),
            'Public user ID: '.$user->getKey(),
            'Nickname: '.$user->nickname,
            'Previous email: '.$emailChange->old_email,
            'New email: '.$emailChange->new_email,
            'Changed at: '.$this->dateTimeString($emailChange, 'changed_at'),
            'Reported at: '.now()->format('Y-m-d H:i:s T'),
            'IP address: '.($emailChange->ip_address ?: 'unknown'),
            'User agent: '.($emailChange->user_agent ?: 'unknown'),
        ]);
    }

    /**
     * Format support-safe timestamps through the model's casted attribute value.
     */
    private function dateTimeString(UserRecoveryKeyEmailChange $emailChange, string $attribute): string
    {
        $value = $emailChange->getAttribute($attribute);

        return $value instanceof Carbon ? $value->format('Y-m-d H:i:s T') : 'unknown time';
    }
}
