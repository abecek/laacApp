<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Models\User;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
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

        if ($user->getRawOriginal('tfs_account_id') !== null) {
            $context['gameAccountId'] = $user->getRawOriginal('tfs_account_id');
        }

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
}
