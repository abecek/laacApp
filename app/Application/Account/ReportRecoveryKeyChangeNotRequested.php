<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Support\Notifications\PublicTicketCreatedNotification;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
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
    public function report(
        User $user,
        UserRecoveryKeyChangeRequest $changeRequest,
        SupportTicketPublicAccessMode $accessMode = SupportTicketPublicAccessMode::AccountUser,
    ): SupportTicket {
        $this->ensureOwnedBy($user, $changeRequest);

        if ($changeRequest->cancellation_support_ticket_id !== null) {
            $existingOpenTicket = $this->existingOpenTicket($changeRequest, $accessMode);

            if ($existingOpenTicket !== null) {
                return $existingOpenTicket;
            }
        }

        $this->ensureCanBeReported($changeRequest);

        /** @var SupportTicket $ticket */
        $ticket = $this->database->connection('app')->transaction(
            fn (): SupportTicket => $this->createOrReuseLockedTicket($user, $changeRequest, $accessMode),
        );

        if (! $ticket->wasRecentlyCreated) {
            return $ticket;
        }

        $this->accountLogger->recoveryKeyChangeReportedNotRequested($user, $changeRequest, $ticket);

        if ($accessMode === SupportTicketPublicAccessMode::AccountUser) {
            $user->notify(new PublicTicketCreatedNotification($ticket));
        }

        return $ticket;
    }

    /**
     * Serialize report creation on the source request so parallel submits cannot create duplicate tickets.
     */
    private function createOrReuseLockedTicket(
        User $user,
        UserRecoveryKeyChangeRequest $changeRequest,
        SupportTicketPublicAccessMode $accessMode,
    ): SupportTicket {
        /** @var UserRecoveryKeyChangeRequest $lockedRequest */
        $lockedRequest = UserRecoveryKeyChangeRequest::query()
            ->whereKey($changeRequest->getKey())
            ->lockForUpdate()
            ->firstOrFail();
        $this->ensureOwnedBy($user, $lockedRequest);

        $existingOpenTicket = $this->existingOpenTicket($lockedRequest, $accessMode);

        if ($existingOpenTicket !== null) {
            return $existingOpenTicket;
        }

        $this->ensureCanBeReported($lockedRequest);

        return $this->createTicket($user, $lockedRequest, $accessMode);
    }

    /**
     * Persist the ticket, its safe first message, and the source-request link in one transaction.
     */
    private function createTicket(
        User $user,
        UserRecoveryKeyChangeRequest $changeRequest,
        SupportTicketPublicAccessMode $accessMode,
    ): SupportTicket {
        $isExternalReporter = $accessMode === SupportTicketPublicAccessMode::ExternalSecurityReporter;

        $ticket = SupportTicket::query()->create([
            'public_user_id' => $user->getKey(),
            'public_access_mode' => $accessMode,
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
            'author_type' => $isExternalReporter
                ? SupportMessageAuthorType::ExternalSecurityReporter
                : SupportMessageAuthorType::PublicUser,
            'author_public_user_id' => $isExternalReporter ? null : $user->getKey(),
            'author_admin_user_id' => null,
            'body' => $this->messageBody($changeRequest),
            'is_internal_note' => false,
        ]);

        $changeRequest->forceFill([
            'cancellation_support_ticket_id' => $ticket->getKey(),
        ])->save();

        return $ticket->load(['firstMessage', 'publicUser']);
    }

    /**
     * Reject cross-account report attempts before ticket state can be inspected or changed.
     */
    private function ensureOwnedBy(User $user, UserRecoveryKeyChangeRequest $changeRequest): void
    {
        if ((int) $changeRequest->user_id !== (int) $user->getKey()) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'This recovery key change request does not belong to your account.',
            ]);
        }
    }

    /**
     * Allow reports only while the recovery-key change remains operationally relevant.
     */
    private function ensureCanBeReported(UserRecoveryKeyChangeRequest $changeRequest): void
    {
        if (! $this->canBeReported($changeRequest)) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'Only pending or activated recovery key changes can be reported.',
            ]);
        }
    }

    /**
     * Reuse only still-open security tickets; closed/resolved reports may need a fresh admin review.
     */
    private function existingOpenTicket(
        UserRecoveryKeyChangeRequest $changeRequest,
        SupportTicketPublicAccessMode $accessMode,
    ): ?SupportTicket {
        if ($changeRequest->cancellation_support_ticket_id === null) {
            return null;
        }

        /** @var SupportTicket|null $ticket */
        $ticket = SupportTicket::query()->find($changeRequest->cancellation_support_ticket_id);

        if ($ticket === null || ! $ticket->status->isOpen() || $ticket->public_access_mode !== $accessMode) {
            return null;
        }

        return $ticket;
    }

    /**
     * Build a safe support message that includes identifiers and timestamps, but no recovery key material.
     */
    private function messageBody(UserRecoveryKeyChangeRequest $changeRequest): string
    {
        $lines = [
            'The account owner reports that they did not request this recovery key change.',
            'Recovery key change request ID: '.$changeRequest->getKey(),
            'Status: '.$changeRequest->getRawOriginal('status'),
            'Requested at: '.$this->dateTimeString($changeRequest, 'requested_at'),
            'Scheduled activation at: '.$this->dateTimeString($changeRequest, 'activates_at'),
        ];

        if ($changeRequest->getRawOriginal('status') === RecoveryKeyChangeStatus::Activated->value) {
            $lines[] = 'Activated at: '.$this->dateTimeString($changeRequest, 'activated_at');
            $lines[] = 'Please review the account immediately; this recovery key change is already active.';

            return implode("\n", $lines);
        }

        $lines[] = 'Please review and stop the pending process if the report is valid.';

        return implode("\n", $lines);
    }

    /**
     * Only pending and activated recovery-key changes can start the security report flow.
     */
    private function canBeReported(UserRecoveryKeyChangeRequest $changeRequest): bool
    {
        return in_array($changeRequest->getRawOriginal('status'), [
            RecoveryKeyChangeStatus::Pending->value,
            RecoveryKeyChangeStatus::Activated->value,
        ], true);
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
