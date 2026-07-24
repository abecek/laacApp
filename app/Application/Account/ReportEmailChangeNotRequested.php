<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ReportEmailChangeNotRequested
{
    public function __construct(
        private DatabaseManager $database,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Create one external security thread for a confirmed unauthorized email change.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function report(UserEmailChangeRequest $changeRequest): SupportTicket
    {
        if ($changeRequest->status !== EmailChangeRequestStatus::Confirmed) {
            throw ValidationException::withMessages([
                'emailChange' => 'Only a confirmed email change can be reported to support.',
            ]);
        }

        if ($changeRequest->support_ticket_id !== null) {
            /** @var SupportTicket $ticket */
            $ticket = $changeRequest->supportTicket()->firstOrFail();

            return $ticket;
        }

        /** @var SupportTicket $ticket */
        $ticket = $this->database->connection('app')->transaction(
            function () use ($changeRequest): SupportTicket {
                /** @var User $user */
                $user = $changeRequest->user()->firstOrFail();
                /** @var Carbon $reportedAt */
                $reportedAt = now();

                $ticket = SupportTicket::query()->create([
                    'public_user_id' => $user->getKey(),
                    'public_access_mode' => SupportTicketPublicAccessMode::ExternalSecurityReporter,
                    'assigned_admin_user_id' => null,
                    'category' => SupportTicketCategoryKey::EmailChangeSecurity,
                    'status' => SupportTicketStatus::WaitingAdmin,
                    'priority' => null,
                    'subject' => 'Authenticated email change was not requested by account owner',
                    'contact_email' => $changeRequest->old_email,
                    'contact_email_hash' => hash('sha256', strtolower($changeRequest->old_email)),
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
                    'body' => $this->messageBody($changeRequest, $user, $reportedAt),
                    'is_internal_note' => false,
                ]);

                $changeRequest->forceFill([
                    'support_ticket_id' => $ticket->getKey(),
                    'reported_at' => $reportedAt,
                ])->save();

                return $ticket->load(['firstMessage', 'publicUser']);
            },
        );

        /** @var User $user */
        $user = $changeRequest->user()->firstOrFail();
        $this->accountLogger->emailChangeReported($user, $changeRequest->refresh(), $ticket);

        return $ticket;
    }

    /**
     * Keep the support message useful while excluding passwords and URL token material.
     */
    private function messageBody(
        UserEmailChangeRequest $changeRequest,
        User $user,
        Carbon $reportedAt,
    ): string {
        return implode("\n", [
            'The previous mailbox owner reports an unauthorized authenticated email change.',
            'Email change request ID: '.$changeRequest->getKey(),
            'Public user ID: '.$user->getKey(),
            'Nickname: '.$user->nickname,
            'Previous email: '.$changeRequest->old_email,
            'New email: '.$changeRequest->new_email,
            'Requested at: '.$changeRequest->requested_at->format('Y-m-d H:i:s T'),
            'Confirmed at: '.$changeRequest->confirmed_at?->format('Y-m-d H:i:s T'),
            'Reported at: '.$reportedAt->format('Y-m-d H:i:s T'),
            'IP address: '.($changeRequest->ip_address ?: 'unknown'),
            'User agent: '.($changeRequest->user_agent ?: 'unknown'),
        ]);
    }
}
