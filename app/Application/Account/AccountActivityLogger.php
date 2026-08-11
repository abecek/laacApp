<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Models\AdminUser;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.TooManyMethods")
 */
class AccountActivityLogger extends DomainActivityLogger
{
    /**
     * Return the dedicated Laravel channel used for account lifecycle activity.
     */
    protected function channelName(): string
    {
        return 'accounts';
    }

    /**
     * Return the required domain logger name used in accounts.log prefixes.
     */
    protected function loggerName(): string
    {
        return 'ACCOUNTS_LOGGER';
    }

    /**
     * Record that a public application user has been created in the app database.
     */
    public function publicUserRegistered(User $user): void
    {
        $this->info('public_user.registered', $this->userContext($user));
    }

    /**
     * Record successful activation email delivery without exposing the raw activation token.
     */
    public function emailVerificationSent(User $user): void
    {
        $this->info('public_user.email_verification_sent', $this->userContext($user));
    }

    /**
     * Record that a pending account has been activated through email verification.
     */
    public function emailVerified(User $user): void
    {
        $this->info('public_user.email_verified', $this->userContext($user));
    }

    /**
     * Record verification resend attempts while preserving neutral public response semantics.
     */
    public function emailVerificationResendRequested(string $email, bool $wasSent): void
    {
        $this->info('public_user.email_verification_resend_requested', [
            'email_hash' => $this->hashIdentifier($email),
            'was_sent' => $wasSent,
        ]);
    }

    /**
     * Record successful public login sessions.
     */
    public function publicLoginSucceeded(User $user, ?string $ipAddress): void
    {
        $this->info('public_user.login_succeeded', [
            ...$this->userContext($user),
            'ipAddress' => $ipAddress,
        ]);
    }

    /**
     * Record rejected login attempts without storing raw emails, nicknames, or passwords.
     */
    public function publicLoginRejected(string $identifier, string $reason, ?string $ipAddress): void
    {
        $this->info('public_user.login_rejected', [
            'identifierHash' => $this->hashIdentifier($identifier),
            'reason' => $reason,
            'ipAddress' => $ipAddress,
        ]);
    }

    public function publicTwoFactorStateChanged(User $user, string $state): void
    {
        $this->info('public_user.two_factor_state_changed', [
            ...$this->userContext($user),
            'state' => $state,
        ]);
    }

    public function publicTwoFactorRecoveryCodesRegenerated(User $user): void
    {
        $this->info('public_user.two_factor_recovery_codes_regenerated', $this->userContext($user));
    }

    public function publicTwoFactorRecoveryCodeUsed(User $user): void
    {
        $this->info('public_user.two_factor_recovery_code_used', $this->userContext($user));
    }

    public function publicTwoFactorResetRequested(User $user, int $requestId): void
    {
        $this->info('public_user.two_factor_reset_requested', [
            ...$this->userContext($user),
            'twoFactorResetRequestId' => $requestId,
        ]);
    }

    public function publicTwoFactorResetCancelled(User $user, int $requestId): void
    {
        $this->info('public_user.two_factor_reset_cancelled', [
            ...$this->userContext($user),
            'twoFactorResetRequestId' => $requestId,
        ]);
    }

    public function publicTwoFactorResetCompleted(User $user, string $source): void
    {
        $this->info('public_user.two_factor_reset_completed', [
            ...$this->userContext($user),
            'source' => $source,
        ]);
    }

    public function publicTwoFactorNotificationFailed(User $user, string $event, Throwable $exception): void
    {
        $this->error('public_user.two_factor_notification_failed', [
            ...$this->userContext($user),
            'event' => $event,
            ...$this->exceptionContext($exception),
        ]);
    }

    public function publicTwoFactorResetActivationFailed(int $requestId, Throwable $exception): void
    {
        $this->error('public_user.two_factor_reset_activation_failed', [
            'twoFactorResetRequestId' => $requestId,
            ...$this->exceptionContext($exception),
        ]);
    }

    /**
     * Record explicit public logout actions.
     */
    public function publicLogout(User $user, ?string $ipAddress): void
    {
        $this->info('public_user.logout', [
            ...$this->userContext($user),
            'ipAddress' => $ipAddress,
        ]);
    }

    /**
     * Record that a password change confirmation email was requested by an authenticated user.
     */
    public function passwordChangeRequested(User $user): void
    {
        $this->info('public_user.password_change_requested', $this->userContext($user));
    }

    /**
     * Record the moment an authenticated password change is actually applied.
     */
    public function passwordChanged(User $user): void
    {
        $this->info('public_user.password_changed', $this->userContext($user));
    }

    /**
     * Record unexpected password change confirmation failures without logging raw URL tokens.
     */
    public function passwordChangeConfirmationFailed(User $user, Throwable $exception): void
    {
        $this->error('public_user.password_change_confirmation_failed', [
            ...$this->userContext($user),
            ...$this->exceptionContext($exception),
        ]);
    }

    /**
     * Record forgot-password requests without exposing whether the email exists publicly.
     */
    public function passwordResetRequested(string $email, ?User $eligibleUser): void
    {
        $context = [
            'emailHash' => $this->hashIdentifier($email),
            'wasSent' => $eligibleUser !== null,
        ];

        if ($eligibleUser !== null) {
            $context = [
                ...$context,
                ...$this->userContext($eligibleUser),
            ];
        }

        $this->info('public_user.password_reset_requested', $context);
    }

    /**
     * Record the moment a guest password reset is actually applied.
     */
    public function passwordResetCompleted(User $user): void
    {
        $this->info('public_user.password_reset_completed', $this->userContext($user));
    }

    /** Record an identity created from a pre-existing engine account through a one-time link. */
    public function gameAccountReconstructed(User $user): void
    {
        $this->info('public_user.game_account_reconstructed', $this->userContext($user));
    }

    /**
     * Record unexpected password reset page failures without exposing token material.
     */
    public function passwordResetPageFailed(User $user, Throwable $exception): void
    {
        $this->error('public_user.password_reset_page_failed', [
            ...$this->userContext($user),
            ...$this->exceptionContext($exception),
        ]);
    }

    /**
     * Record profile metadata changes without logging phone numbers or other submitted values.
     *
     * @param  list<string>  $changedFields
     */
    public function profileUpdated(User $user, array $changedFields): void
    {
        $this->info('public_user.profile_updated', [
            ...$this->userContext($user),
            'changedFields' => $changedFields,
        ]);
    }

    /**
     * Record required agreement acceptances without storing agreement body text in the activity log.
     *
     * @param  list<int>  $agreementVersionIds
     */
    public function requiredAgreementsAccepted(User $user, array $agreementVersionIds): void
    {
        $this->info('public_user.required_agreements_accepted', [
            ...$this->userContext($user),
            'agreementVersionIds' => $agreementVersionIds,
        ]);
    }

    /**
     * Record optional agreement preference changes without storing agreement body text.
     */
    public function optionalAgreementPreferenceUpdated(
        User $user,
        string $agreementKey,
        int $agreementId,
        int $agreementVersionId,
        bool $isAccepted,
    ): void {
        $this->info('public_user.optional_agreement_preference_updated', [
            ...$this->userContext($user),
            'agreementKey' => $agreementKey,
            'agreementId' => $agreementId,
            'agreementVersionId' => $agreementVersionId,
            'isAccepted' => $isAccepted,
        ]);
    }

    /**
     * Record initial recovery-key generation without logging the raw recovery key or hash.
     */
    public function recoveryKeyGenerated(User $user, Carbon $generatedAt): void
    {
        $this->info('public_user.recovery_key_generated', [
            ...$this->userContext($user),
            'generatedAt' => $generatedAt->toDateTimeString(),
        ]);
    }

    /**
     * Record delayed recovery-key rotation requests without logging pending key material.
     */
    public function recoveryKeyChangeRequested(User $user, UserRecoveryKeyChangeRequest $changeRequest): void
    {
        $this->info('public_user.recovery_key_change_requested', [
            ...$this->userContext($user),
            'recoveryKeyChangeRequestId' => $changeRequest->getKey(),
            'requestedAt' => $this->dateTimeString($changeRequest, 'requested_at'),
            'activatesAt' => $this->dateTimeString($changeRequest, 'activates_at'),
        ]);
    }

    /**
     * Record delayed recovery-key activation after the scheduler applies it.
     */
    public function recoveryKeyChangeActivated(User $user, UserRecoveryKeyChangeRequest $changeRequest): void
    {
        $this->info('public_user.recovery_key_change_activated', [
            ...$this->userContext($user),
            'recoveryKeyChangeRequestId' => $changeRequest->getKey(),
            'activatedAt' => $this->dateTimeString($changeRequest, 'activated_at'),
        ]);
    }

    /**
     * Record user reports that a delayed recovery-key change was not requested by them.
     */
    public function recoveryKeyChangeReportedNotRequested(
        User $user,
        UserRecoveryKeyChangeRequest $changeRequest,
        SupportTicket $ticket,
    ): void {
        $this->info('public_user.recovery_key_change_reported_not_requested', [
            ...$this->userContext($user),
            'recoveryKeyChangeRequestId' => $changeRequest->getKey(),
            'supportTicketId' => $ticket->getKey(),
        ]);
    }

    /**
     * Record admin cancellation of a pending delayed recovery-key change.
     */
    public function recoveryKeyChangeCancelled(
        User $user,
        UserRecoveryKeyChangeRequest $changeRequest,
        AdminUser $actor,
    ): void {
        $this->info('public_user.recovery_key_change_cancelled', [
            ...$this->userContext($user),
            'recoveryKeyChangeRequestId' => $changeRequest->getKey(),
            'supportTicketId' => $changeRequest->cancellation_support_ticket_id,
            'actorAdminUserId' => $actor->getKey(),
            'cancelledAt' => $this->dateTimeString($changeRequest, 'cancelled_at'),
        ]);
    }

    /**
     * Record one recovery-key activation batch summary.
     *
     * @param  array{processed: int, activated: int, skipped: int, failed: int}  $summary
     */
    public function recoveryKeyChangeActivationBatchFinished(array $summary): void
    {
        $this->info('public_user.recovery_key_change_activation_batch_finished', $summary);
    }

    /**
     * Record unexpected failures for one pending recovery-key activation candidate.
     */
    public function recoveryKeyChangeActivationFailed(int $changeRequestId, Throwable $exception): void
    {
        $this->error('public_user.recovery_key_change_activation_failed', [
            'recoveryKeyChangeRequestId' => $changeRequestId,
            ...$this->exceptionContext($exception),
        ]);
    }

    /**
     * Record an authenticated email-change request without logging either mailbox or token material.
     */
    public function emailChangeRequested(User $user, UserEmailChangeRequest $changeRequest): void
    {
        $this->info('public_user.email_change_requested', [
            'userId' => $user->getKey(),
            'emailChangeRequestId' => $changeRequest->getKey(),
            'requestedAt' => $changeRequest->requested_at->toDateTimeString(),
            'expiresAt' => $changeRequest->expires_at->toDateTimeString(),
        ]);
    }

    /**
     * Record confirmed identity movement without including old or new email values.
     */
    public function emailChangeConfirmed(User $user, UserEmailChangeRequest $changeRequest): void
    {
        $this->info('public_user.email_change_confirmed', [
            'userId' => $user->getKey(),
            'emailChangeRequestId' => $changeRequest->getKey(),
            'confirmedAt' => $changeRequest->confirmed_at?->toDateTimeString(),
        ]);
    }

    /**
     * Record unexpected confirmation failures without writing tokenized request URLs.
     */
    public function emailChangeConfirmationFailed(
        UserEmailChangeRequest $changeRequest,
        Throwable $exception,
    ): void {
        $this->error('public_user.email_change_confirmation_failed', [
            'userId' => $changeRequest->user_id,
            'emailChangeRequestId' => $changeRequest->getKey(),
            ...$this->exceptionContext($exception),
        ]);
    }

    /**
     * Record notification delivery failures without exposing mailbox addresses or one-time tokens.
     */
    public function emailChangeNotificationFailed(
        User $user,
        UserEmailChangeRequest $changeRequest,
        Throwable $exception,
    ): void {
        $this->error('public_user.email_change_notification_failed', [
            'userId' => $user->getKey(),
            'emailChangeRequestId' => $changeRequest->getKey(),
            'method' => $changeRequest->method->value,
            'status' => $changeRequest->status->value,
            'exceptionClass' => $exception::class,
        ]);
    }

    /**
     * Record cancellation without exposing security-link material.
     */
    public function emailChangeCancelled(User $user, UserEmailChangeRequest $changeRequest): void
    {
        $this->info('public_user.email_change_cancelled', [
            'userId' => $user->getKey(),
            'emailChangeRequestId' => $changeRequest->getKey(),
            'cancelledAt' => $changeRequest->cancelled_at?->toDateTimeString(),
        ]);
    }

    /**
     * Record the support ticket created after an old-mailbox security report.
     */
    public function emailChangeReported(
        User $user,
        UserEmailChangeRequest $changeRequest,
        SupportTicket $ticket,
    ): void {
        $this->info('public_user.email_change_reported', [
            'userId' => $user->getKey(),
            'emailChangeRequestId' => $changeRequest->getKey(),
            'supportTicketId' => $ticket->getKey(),
        ]);
    }

    /**
     * Keep user context useful for operators without including secrets or token material.
     *
     * @return array<string, mixed>
     */
    private function userContext(User $user): array
    {
        $context = [
            'userId' => $user->getKey(),
            'email' => $user->email,
            'nickname' => $user->nickname,
            'status' => $user->getRawOriginal('status'),
        ];

        return $context;
    }

    /**
     * Keep exception details useful for operators without adding stack traces or request URLs with tokens.
     *
     * @return array<string, mixed>
     */
    private function exceptionContext(Throwable $exception): array
    {
        return [
            'exceptionClass' => $exception::class,
            'exceptionMessage' => $exception->getMessage(),
        ];
    }

    /**
     * Format recovery-key request timestamps while keeping Eloquent casts explicit for static analysis.
     */
    private function dateTimeString(UserRecoveryKeyChangeRequest $changeRequest, string $attribute): ?string
    {
        $value = $changeRequest->getAttribute($attribute);

        return $value instanceof Carbon ? $value->toDateTimeString() : null;
    }
}
