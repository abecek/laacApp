<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\RecoveryKeyLookupDigester;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use Illuminate\Cache\RateLimiter;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.TooManyMethods")
 */
class PublicAuthRateLimiter
{
    /**
     * Apply backend rate limiting to public auth forms independently from frontend behavior.
     */
    public function __construct(
        private readonly PublicAuthConfiguration $authConfig,
        private readonly PublicTwoFactorConfiguration $twoFactorConfig,
        private readonly RateLimiter $rateLimiter,
        private readonly RecoveryKeyLookupDigester $recoveryKeyDigester,
    ) {}

    /**
     * Count and enforce registration attempts for a source IP.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitRegistration(?string $ipAddress): void
    {
        $this->hit(
            $this->registrationKey($ipAddress),
            $this->authConfig->registrationRateLimitPerMinute(),
            60,
        );
    }

    /**
     * Count and enforce verification resend attempts for a source IP and email hash.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitVerificationResend(?string $ipAddress, string $email): void
    {
        $this->hit(
            $this->resendKey($ipAddress, $email),
            $this->authConfig->resendRateLimitPerMinute(),
            60,
        );
    }

    /**
     * Stop login attempts after too many failed credentials for the same source and identifier.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function ensureLoginIsAllowed(?string $ipAddress, string $identifier): void
    {
        $rateLimitKey = $this->loginKey($ipAddress, $identifier);
        $maximumAttempts = $this->authConfig->loginFailedAttemptsLimit();

        if ($this->rateLimiter->tooManyAttempts($rateLimitKey, $maximumAttempts)) {
            throw new PublicAuthRateLimitExceededException(
                $this->rateLimiter->availableIn($rateLimitKey),
            );
        }
    }

    /**
     * Count a failed public login attempt after credentials or account state were rejected.
     */
    public function hitFailedLogin(?string $ipAddress, string $identifier): void
    {
        $this->rateLimiter->hit(
            $this->loginKey($ipAddress, $identifier),
            $this->authConfig->loginFailedAttemptsDecaySeconds(),
        );
    }

    /**
     * Clear failed login attempts after a successful authentication for the same source and identifier.
     */
    public function clearFailedLoginAttempts(?string $ipAddress, string $identifier): void
    {
        $this->rateLimiter->clear($this->loginKey($ipAddress, $identifier));
    }

    /**
     * Count public MFA challenge attempts independently from password failures.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitTwoFactorChallenge(int $userId, ?string $ipAddress): void
    {
        $this->hit(
            $this->twoFactorChallengeKey($userId, $ipAddress),
            $this->twoFactorConfig->challengeAttempts(),
            $this->twoFactorConfig->challengeTtlMinutes() * 60,
        );
    }

    public function clearTwoFactorChallengeAttempts(int $userId, ?string $ipAddress): void
    {
        $this->rateLimiter->clear($this->twoFactorChallengeKey($userId, $ipAddress));
    }

    /**
     * Bound anonymous recovery-key reset attempts by source and submitted credential fingerprint.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitTwoFactorReset(?string $ipAddress, string $recoveryKey): void
    {
        $this->hit(
            'public-auth:two-factor-reset-source:'.($ipAddress ?: 'unknown'),
            $this->twoFactorConfig->resetAttempts(),
            $this->twoFactorConfig->resetDecaySeconds(),
        );
        $this->hit(
            sprintf(
                'public-auth:two-factor-reset:%s:%s',
                $ipAddress ?: 'unknown',
                $this->recoveryKeyDigester->rateLimitFingerprint($recoveryKey),
            ),
            $this->twoFactorConfig->resetAttempts(),
            $this->twoFactorConfig->resetDecaySeconds(),
        );
    }

    /**
     * Count authenticated password change requests for the current user and source IP.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitPasswordChangeRequest(int $userId, ?string $ipAddress): void
    {
        $this->hit(
            $this->passwordChangeKey($userId, $ipAddress),
            $this->authConfig->passwordChangeRateLimitPerMinute(),
            $this->authConfig->passwordChangeRequestRateLimitDecaySeconds(),
        );
    }

    /**
     * Count authenticated email-change requests for the current user and source.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitEmailChangeRequest(int $userId, ?string $ipAddress): void
    {
        $this->hit(
            $this->emailChangeRequestKey($userId, $ipAddress),
            $this->authConfig->emailChangeRequestLimitPerPeriod(),
            $this->authConfig->emailChangeRequestDecaySeconds(),
        );
    }

    /**
     * Count email-change confirmation submits without storing the raw token in cache.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitEmailChangeConfirm(?string $ipAddress, int $requestId, string $rawToken): void
    {
        $this->hit(
            $this->emailChangeConfirmKey($ipAddress, $requestId, $rawToken),
            $this->authConfig->emailChangeConfirmLimitPerPeriod(),
            $this->authConfig->emailChangeConfirmDecaySeconds(),
        );
    }

    /**
     * Count password change confirmation submits for a source, user, and raw URL token.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitPasswordChangeConfirm(?string $ipAddress, int $userId, string $rawToken): void
    {
        $this->hit(
            $this->passwordChangeConfirmKey($ipAddress, $userId, $rawToken),
            $this->authConfig->passwordChangeConfirmRateLimitPerPeriod(),
            $this->authConfig->passwordChangeConfirmRateLimitDecaySeconds(),
        );
    }

    /**
     * Count forgot-password requests without storing raw email addresses in limiter keys.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitPasswordResetRequest(?string $ipAddress, string $email): void
    {
        $this->hit(
            $this->passwordResetRequestKey($ipAddress, $email),
            $this->authConfig->passwordResetRequestRateLimitPerMinute(),
            $this->authConfig->passwordResetRequestRateLimitDecaySeconds(),
        );
    }

    /**
     * Count reset form submissions for a source, user, and raw URL token.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitPasswordResetSubmit(?string $ipAddress, int $userId, string $rawToken): void
    {
        $this->hit(
            $this->passwordResetSubmitKey($ipAddress, $userId, $rawToken),
            $this->authConfig->passwordResetSubmitRateLimitPerMinute(),
            $this->authConfig->passwordResetSubmitRateLimitDecaySeconds(),
        );
    }

    /**
     * Count recovery-key email change attempts without storing raw recovery keys in limiter keys.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    public function hitRecoveryKeyEmailChange(?string $ipAddress, string $recoveryKey): void
    {
        $this->hit(
            $this->recoveryKeyEmailChangeSourceKey($ipAddress),
            $this->authConfig->recoveryKeyEmailChangeSourceRateLimitPerPeriod(),
            $this->authConfig->recoveryKeyEmailChangeSourceRateLimitDecaySeconds(),
        );
        $this->hit(
            $this->recoveryKeyEmailChangeKey($ipAddress, $recoveryKey),
            $this->authConfig->recoveryKeyEmailChangeRateLimitPerPeriod(),
            $this->authConfig->recoveryKeyEmailChangeRateLimitDecaySeconds(),
        );
    }

    /**
     * Apply a fixed-window limiter and hide implementation keys from callers.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    private function hit(string $rateLimitKey, int $maximumAttempts, int $decaySeconds): void
    {
        if ($this->rateLimiter->tooManyAttempts($rateLimitKey, $maximumAttempts)) {
            throw new PublicAuthRateLimitExceededException(
                $this->rateLimiter->availableIn($rateLimitKey),
            );
        }

        $this->rateLimiter->hit($rateLimitKey, $decaySeconds);
    }

    /**
     * Build a stable registration limiter key for the current network source.
     */
    private function registrationKey(?string $ipAddress): string
    {
        return 'public-auth:register:'.($ipAddress ?: 'unknown');
    }

    /**
     * Build a resend limiter key that avoids storing raw email addresses in cache keys.
     */
    private function resendKey(?string $ipAddress, string $email): string
    {
        return sprintf(
            'public-auth:verification-resend:%s:%s',
            $ipAddress ?: 'unknown',
            hash('sha256', strtolower(trim($email))),
        );
    }

    /**
     * Build a login limiter key without storing raw emails or nicknames in cache keys.
     */
    private function loginKey(?string $ipAddress, string $identifier): string
    {
        return sprintf(
            'public-auth:login:%s:%s',
            $ipAddress ?: 'unknown',
            hash('sha256', strtolower(trim($identifier))),
        );
    }

    private function twoFactorChallengeKey(int $userId, ?string $ipAddress): string
    {
        return sprintf('public-auth:two-factor-challenge:%d:%s', $userId, $ipAddress ?: 'unknown');
    }

    /**
     * Build a password change limiter key from the authenticated user and current network source.
     */
    private function passwordChangeKey(int $userId, ?string $ipAddress): string
    {
        return sprintf('public-auth:password-change:%d:%s', $userId, $ipAddress ?: 'unknown');
    }

    /**
     * Build an authenticated email-change limiter key without including either mailbox.
     */
    private function emailChangeRequestKey(int $userId, ?string $ipAddress): string
    {
        return sprintf('public-auth:email-change:%d:%s', $userId, $ipAddress ?: 'unknown');
    }

    /**
     * Build a confirmation key from the request identity and a raw-token hash.
     */
    private function emailChangeConfirmKey(?string $ipAddress, int $requestId, string $rawToken): string
    {
        return sprintf(
            'public-auth:email-change-confirm:%s:%d:%s',
            $ipAddress ?: 'unknown',
            $requestId,
            hash('sha256', $rawToken),
        );
    }

    /**
     * Build a password change confirmation key without storing the raw token.
     */
    private function passwordChangeConfirmKey(?string $ipAddress, int $userId, string $rawToken): string
    {
        return sprintf(
            'public-auth:password-change-confirm:%s:%d:%s',
            $ipAddress ?: 'unknown',
            $userId,
            hash('sha256', $rawToken),
        );
    }

    /**
     * Build a forgot-password limiter key without exposing the raw email.
     */
    private function passwordResetRequestKey(?string $ipAddress, string $email): string
    {
        return sprintf(
            'public-auth:password-reset-request:%s:%s',
            $ipAddress ?: 'unknown',
            hash('sha256', strtolower(trim($email))),
        );
    }

    /**
     * Build a reset submit limiter key without storing the raw token.
     */
    private function passwordResetSubmitKey(?string $ipAddress, int $userId, string $rawToken): string
    {
        return sprintf(
            'public-auth:password-reset-submit:%s:%d:%s',
            $ipAddress ?: 'unknown',
            $userId,
            hash('sha256', $rawToken),
        );
    }

    /**
     * Build a recovery-key email-change limiter key without exposing raw recovery keys.
     */
    private function recoveryKeyEmailChangeKey(?string $ipAddress, string $recoveryKey): string
    {
        return sprintf(
            'public-auth:recovery-key-email-change:%s:%s',
            $ipAddress ?: 'unknown',
            $this->recoveryKeyDigester->rateLimitFingerprint($recoveryKey),
        );
    }

    /**
     * Prevent recovery-key enumeration by rotating submitted keys from one network source.
     */
    private function recoveryKeyEmailChangeSourceKey(?string $ipAddress): string
    {
        return 'public-auth:recovery-key-email-change-source:'.($ipAddress ?: 'unknown');
    }
}
