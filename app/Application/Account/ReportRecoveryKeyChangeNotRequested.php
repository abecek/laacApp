<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Support\Notifications\PublicUserSupportTicketCreatedNotification;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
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
final readonly class ReportRecoveryKeyChangeNotRequested
{
    public function __construct(
        private DatabaseManager $database,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Create a dedicated password-security support ticket for a pending recovery-key change.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function report(User $user, UserRecoveryKeyChangeRequest $changeRequest): SupportTicket
    {
        if ((int) $changeRequest->user_id !== (int) $user->getKey()) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'This recovery key change request does not belong to your account.',
            ]);
        }

        if ($changeRequest->cancellation_support_ticket_id !== null) {
            /** @var SupportTicket $ticket */
            $ticket = SupportTicket::query()->findOrFail($changeRequest->cancellation_support_ticket_id);

            return $ticket;
        }

        if ($changeRequest->getRawOriginal('status') !== RecoveryKeyChangeStatus::Pending->value) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'Only pending recovery key changes can be reported.',
            ]);
        }

        /** @var SupportTicket $ticket */
        $ticket = $this->database->connection('app')->transaction(
            function () use ($user, $changeRequest): SupportTicket {
                $ticket = SupportTicket::query()->create([
                    'public_user_id' => $user->getKey(),
                    'assigned_admin_user_id' => null,
                    'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
                    'status' => SupportTicketStatus::WaitingAdmin,
                    'priority' => null,
                    'subject' => 'Recovery key change was not requested by account owner',
                    'contact_email' => $user->email,
                    'contact_email_hash' => hash('sha256', strtolower((string) $user->email)),
                    'game_position_x' => null,
                    'game_position_y' => null,
                    'game_position_z' => null,
                    'last_public_reply_at' => now(),
                    'last_admin_reply_at' => null,
                    'last_activity_at' => now(),
                ]);

                SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->getKey(),
                    'author_type' => SupportMessageAuthorType::PublicUser,
                    'author_public_user_id' => $user->getKey(),
                    'author_admin_user_id' => null,
                    'body' => $this->messageBody($changeRequest),
                    'is_internal_note' => false,
                ]);

                $changeRequest->forceFill([
                    'cancellation_support_ticket_id' => $ticket->getKey(),
                ])->save();

                return $ticket->load(['firstMessage', 'publicUser']);
            }
        );

        $this->accountLogger->recoveryKeyChangeReportedNotRequested($user, $changeRequest, $ticket);
        $user->notify(new PublicUserSupportTicketCreatedNotification($ticket));

        return $ticket;
    }

    /**
     * Build a safe support message that includes identifiers and timestamps, but no recovery key material.
     */
    private function messageBody(UserRecoveryKeyChangeRequest $changeRequest): string
    {
        return implode("\n", [
            'The account owner reports that they did not request this recovery key change.',
            'Recovery key change request ID: '.$changeRequest->getKey(),
            'Requested at: '.$this->dateTimeString($changeRequest, 'requested_at'),
            'Scheduled activation at: '.$this->dateTimeString($changeRequest, 'activates_at'),
            'Please review and stop the pending process if the report is valid.',
        ]);
    }

    /**
     * Format support-safe timestamps through the request model's casted attribute value.
     */
    private function dateTimeString(UserRecoveryKeyChangeRequest $changeRequest, string $attribute): string
    {
        $value = $changeRequest->getAttribute($attribute);

        return $value instanceof Carbon ? $value->format('Y-m-d H:i:s T') : 'unknown time';
    }
}
