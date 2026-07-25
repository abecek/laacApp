<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.TooManyMethods")
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 */
final readonly class PublicAuthConfiguration
{
    private const int MIN_TOKEN_TTL_MINUTES = 5;

    private const int MAX_TOKEN_TTL_MINUTES = 10_080;

    private const int MIN_EMAIL_CHANGE_COOLDOWN_DAYS = 0;

    private const int MAX_EMAIL_CHANGE_COOLDOWN_DAYS = 3650;

    private const int MIN_RATE_LIMIT = 1;

    private const int MAX_RATE_LIMIT = 60;

    private const int MIN_COOLDOWN_SECONDS = 0;

    private const int MAX_COOLDOWN_SECONDS = 3_600;

    private const int MIN_RATE_LIMIT_DECAY_SECONDS = 60;

    private const int MAX_RATE_LIMIT_DECAY_SECONDS = 86_400;

    private const int MIN_RECOVERY_KEY_CHANGE_DELAY_SECONDS = 60;

    private const int MAX_RECOVERY_KEY_CHANGE_DELAY_SECONDS = 2_592_000;

    private const int MIN_RECOVERY_KEY_CHANGE_COOLDOWN_SECONDS = 0;

    private const int MAX_RECOVERY_KEY_CHANGE_COOLDOWN_SECONDS = 31_536_000;

    private const int MIN_RECOVERY_KEY_USAGE_COOLDOWN_DAYS = 0;

    private const int MAX_RECOVERY_KEY_USAGE_COOLDOWN_DAYS = 3650;

    private const int MIN_RECOVERY_KEY_CHANGE_BATCH_SIZE = 1;

    private const int MAX_RECOVERY_KEY_CHANGE_BATCH_SIZE = 1_000;

    private const int MIN_FAILED_LOGIN_LIMIT = 1;

    private const int MAX_FAILED_LOGIN_LIMIT = 50;

    private const int MIN_FAILED_LOGIN_DECAY_SECONDS = 60;

    private const int MAX_FAILED_LOGIN_DECAY_SECONDS = 86_400;

    private const int MIN_PUBLIC_SESSION_LIFETIME_MINUTES = 5;

    private const int MAX_PUBLIC_SESSION_LIFETIME_MINUTES = 10_080;

    private const int MIN_PUBLIC_LOGIN_HISTORY_DISPLAY_LIMIT = 5;

    private const int MAX_PUBLIC_LOGIN_HISTORY_DISPLAY_LIMIT = 500;

    private const int MIN_PUBLIC_LOGIN_HISTORY_RETENTION_DAYS = 1;

    private const int MAX_PUBLIC_LOGIN_HISTORY_RETENTION_DAYS = 3650;

    private const int MIN_PUBLIC_LOGIN_HISTORY_CLEANUP_BATCH_SIZE = 1;

    private const int MAX_PUBLIC_LOGIN_HISTORY_CLEANUP_BATCH_SIZE = 10_000;

    /**
     * @var list<string>
     */
    private const array LOGIN_IDENTIFIERS = [
        'email',
        'nickname',
        'email_or_nickname',
    ];

    /**
     * @var list<string>
     */
    private const array RECOVERY_KEY_CHANGE_MODES = [
        'enabled',
        'disabled',
        'shop',
    ];

    public function __construct(
        private ConfigRepository $config,
    ) {}

    /**
     * Return the normalized lifetime for newly generated email verification tokens.
     */
    public function emailVerificationTokenTtlMinutes(): int
    {
        return $this->normalizedInteger(
            'accounts.email_verification.token_ttl_minutes',
            1440,
            self::MIN_TOKEN_TTL_MINUTES,
            self::MAX_TOKEN_TTL_MINUTES,
        );
    }

    /**
     * Return the public registration submit limit per minute and source IP.
     */
    public function registrationRateLimitPerMinute(): int
    {
        return $this->normalizedInteger(
            'accounts.registration.rate_limit_per_minute',
            5,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return the resend submit limit per minute for the combined source IP and email hash.
     */
    public function resendRateLimitPerMinute(): int
    {
        return $this->normalizedInteger(
            'accounts.email_verification.resend_rate_limit_per_minute',
            3,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return the cooldown before a pending account can receive another activation email.
     */
    public function resendCooldownSeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.email_verification.resend_cooldown_seconds',
            60,
            self::MIN_COOLDOWN_SECONDS,
            self::MAX_COOLDOWN_SECONDS,
        );
    }

    /**
     * Decide whether authenticated public users may request a standard email change.
     */
    public function emailChangeEnabled(): bool
    {
        return (bool) $this->config->get('accounts.email_change.enabled', true);
    }

    /**
     * Return the cooldown measured from the last confirmed standard email change.
     */
    public function emailChangeCooldownDays(): int
    {
        return $this->normalizedInteger(
            'accounts.email_change.cooldown_days',
            30,
            self::MIN_EMAIL_CHANGE_COOLDOWN_DAYS,
            self::MAX_EMAIL_CHANGE_COOLDOWN_DAYS,
        );
    }

    /**
     * Return how long the new mailbox may confirm an authenticated change request.
     */
    public function emailChangeTokenTtlMinutes(): int
    {
        return $this->normalizedInteger(
            'accounts.email_change.token_ttl_minutes',
            60,
            self::MIN_TOKEN_TTL_MINUTES,
            self::MAX_TOKEN_TTL_MINUTES,
        );
    }

    /**
     * Return the maximum authenticated email-change requests per configured period.
     */
    public function emailChangeRequestLimitPerPeriod(): int
    {
        return $this->normalizedInteger(
            'accounts.email_change.request_limit_per_period',
            3,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long authenticated email-change request attempts remain counted.
     */
    public function emailChangeRequestDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.email_change.request_decay_seconds',
            3600,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return the maximum confirmation submits per source and one-time token.
     */
    public function emailChangeConfirmLimitPerPeriod(): int
    {
        return $this->normalizedInteger(
            'accounts.email_change.confirm_limit_per_period',
            5,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long authenticated email-change confirmation attempts remain counted.
     */
    public function emailChangeConfirmDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.email_change.confirm_decay_seconds',
            900,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return which public identity field can be used on the login form.
     */
    public function loginIdentifier(): string
    {
        $configuredIdentifier = $this->config->get('accounts.login.identifier');

        if (! is_string($configuredIdentifier)) {
            return 'email';
        }

        if (! in_array($configuredIdentifier, self::LOGIN_IDENTIFIERS, true)) {
            return 'email';
        }

        return $configuredIdentifier;
    }

    /**
     * Return how many failed login attempts are allowed before temporary blocking.
     */
    public function loginFailedAttemptsLimit(): int
    {
        return $this->normalizedInteger(
            'accounts.login.failed_attempts_limit',
            5,
            self::MIN_FAILED_LOGIN_LIMIT,
            self::MAX_FAILED_LOGIN_LIMIT,
        );
    }

    /**
     * Return how long failed login attempts remain counted for a source and identifier.
     */
    public function loginFailedAttemptsDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.login.failed_attempts_decay_seconds',
            900,
            self::MIN_FAILED_LOGIN_DECAY_SECONDS,
            self::MAX_FAILED_LOGIN_DECAY_SECONDS,
        );
    }

    /**
     * Return how many idle minutes a public web session may remain valid.
     */
    public function publicSessionLifetimeMinutes(): int
    {
        return $this->normalizedInteger(
            'accounts.session.lifetime_minutes',
            120,
            self::MIN_PUBLIC_SESSION_LIFETIME_MINUTES,
            self::MAX_PUBLIC_SESSION_LIFETIME_MINUTES,
        );
    }

    /**
     * Decide whether public web sessions should expire when the browser closes.
     */
    public function publicSessionExpireOnClose(): bool
    {
        return (bool) $this->config->get('accounts.session.expire_on_close', false);
    }

    /**
     * Decide whether successful public logins should create audit events.
     */
    public function publicLoginHistoryEnabled(): bool
    {
        return (bool) $this->config->get('accounts.public_login_history.enabled', true);
    }

    /**
     * Return the maximum number of recent login events visible to the public user.
     */
    public function publicLoginHistoryDisplayLimit(): int
    {
        return $this->normalizedInteger(
            'accounts.public_login_history.display_limit',
            50,
            self::MIN_PUBLIC_LOGIN_HISTORY_DISPLAY_LIMIT,
            self::MAX_PUBLIC_LOGIN_HISTORY_DISPLAY_LIMIT,
        );
    }

    /**
     * Decide whether old public login events should be deleted by the scheduled cleanup.
     */
    public function publicLoginHistoryCleanupEnabled(): bool
    {
        return (bool) $this->config->get('accounts.public_login_history.cleanup_enabled', true);
    }

    /**
     * Return how many days of public login history should be retained.
     */
    public function publicLoginHistoryRetentionDays(): int
    {
        return $this->normalizedInteger(
            'accounts.public_login_history.retention_days',
            90,
            self::MIN_PUBLIC_LOGIN_HISTORY_RETENTION_DAYS,
            self::MAX_PUBLIC_LOGIN_HISTORY_RETENTION_DAYS,
        );
    }

    /**
     * Return the scheduler expression for public login history cleanup.
     */
    public function publicLoginHistoryCleanupSchedule(): string
    {
        $schedule = $this->config->get('accounts.public_login_history.cleanup_schedule', '0 3 * * *');

        return is_string($schedule) && trim($schedule) !== '' ? trim($schedule) : '0 3 * * *';
    }

    /**
     * Return the maximum number of old public login events deleted by one cleanup run.
     */
    public function publicLoginHistoryCleanupBatchSize(): int
    {
        return $this->normalizedInteger(
            'accounts.public_login_history.cleanup_batch_size',
            1000,
            self::MIN_PUBLIC_LOGIN_HISTORY_CLEANUP_BATCH_SIZE,
            self::MAX_PUBLIC_LOGIN_HISTORY_CLEANUP_BATCH_SIZE,
        );
    }

    /**
     * Return the normalized lifetime for authenticated password change confirmation tokens.
     */
    public function passwordChangeTokenTtlMinutes(): int
    {
        return $this->normalizedInteger(
            'accounts.password_change.token_ttl_minutes',
            60,
            self::MIN_TOKEN_TTL_MINUTES,
            self::MAX_TOKEN_TTL_MINUTES,
        );
    }

    /**
     * Return the submit limit for authenticated password change requests by user and source IP.
     */
    public function passwordChangeRateLimitPerMinute(): int
    {
        return $this->normalizedInteger(
            'accounts.password_change.request_rate_limit_per_minute',
            3,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long authenticated password change requests remain counted.
     */
    public function passwordChangeRequestRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.password_change.request_rate_limit_decay_seconds',
            60,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return the confirmation submit limit for authenticated password change tokens.
     */
    public function passwordChangeConfirmRateLimitPerPeriod(): int
    {
        return $this->normalizedInteger(
            'accounts.password_change.confirm_rate_limit_per_period',
            5,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long authenticated password change confirmation attempts remain counted.
     */
    public function passwordChangeConfirmRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.password_change.confirm_rate_limit_decay_seconds',
            300,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return the normalized lifetime for guest password reset tokens.
     */
    public function passwordResetTokenTtlMinutes(): int
    {
        return $this->normalizedInteger(
            'accounts.password_reset.token_ttl_minutes',
            60,
            self::MIN_TOKEN_TTL_MINUTES,
            self::MAX_TOKEN_TTL_MINUTES,
        );
    }

    /**
     * Return the forgot-password submit limit by source IP and normalized email hash.
     */
    public function passwordResetRequestRateLimitPerMinute(): int
    {
        return $this->normalizedInteger(
            'accounts.password_reset.request_rate_limit_per_minute',
            3,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long forgot-password requests remain counted.
     */
    public function passwordResetRequestRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.password_reset.request_rate_limit_decay_seconds',
            60,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return the reset form submit limit by source IP, user, and token hash.
     */
    public function passwordResetSubmitRateLimitPerMinute(): int
    {
        return $this->normalizedInteger(
            'accounts.password_reset.submit_rate_limit_per_minute',
            5,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long guest password reset form submissions remain counted.
     */
    public function passwordResetSubmitRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.password_reset.submit_rate_limit_decay_seconds',
            300,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return whether public users can request delayed recovery-key changes.
     */
    public function recoveryKeyChangeMode(): string
    {
        $configuredMode = $this->config->get('accounts.recovery_key.change_mode');

        if (! is_string($configuredMode)) {
            return 'enabled';
        }

        return in_array($configuredMode, self::RECOVERY_KEY_CHANGE_MODES, true) ? $configuredMode : 'enabled';
    }

    /**
     * Return how long a requested recovery-key change waits before activation.
     */
    public function recoveryKeyChangeActivationDelaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.change_activation_delay_seconds',
            604800,
            self::MIN_RECOVERY_KEY_CHANGE_DELAY_SECONDS,
            self::MAX_RECOVERY_KEY_CHANGE_DELAY_SECONDS,
        );
    }

    /**
     * Return how long users must wait after generation before requesting another recovery key.
     */
    public function recoveryKeyChangeAfterGenerationCooldownSeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.change_after_generation_cooldown_seconds',
            2592000,
            self::MIN_RECOVERY_KEY_CHANGE_COOLDOWN_SECONDS,
            self::MAX_RECOVERY_KEY_CHANGE_COOLDOWN_SECONDS,
        );
    }

    /**
     * Return the scheduler expression for delayed recovery-key activation.
     */
    public function recoveryKeyChangeSchedule(): string
    {
        $schedule = $this->config->get('accounts.recovery_key.change_schedule', '*/15 * * * *');

        return is_string($schedule) && $schedule !== '' ? $schedule : '*/15 * * * *';
    }

    /**
     * Return the maximum number of pending recovery-key changes processed by one command run.
     */
    public function recoveryKeyChangeBatchSize(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.change_batch_size',
            100,
            self::MIN_RECOVERY_KEY_CHANGE_BATCH_SIZE,
            self::MAX_RECOVERY_KEY_CHANGE_BATCH_SIZE,
        );
    }

    /**
     * Return how long a recovery key must wait before it can be used for another recovery action.
     */
    public function recoveryKeyUsageCooldownDays(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.usage_cooldown_days',
            30,
            self::MIN_RECOVERY_KEY_USAGE_COOLDOWN_DAYS,
            self::MAX_RECOVERY_KEY_USAGE_COOLDOWN_DAYS,
        );
    }

    /**
     * Return the submit limit for recovery-key email change attempts by source IP and recovery-key hash.
     */
    public function recoveryKeyEmailChangeRateLimitPerPeriod(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.email_change_rate_limit_per_period',
            5,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long recovery-key email change attempts remain counted.
     */
    public function recoveryKeyEmailChangeRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.email_change_rate_limit_decay_seconds',
            900,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Return the global source-IP limit that cannot be bypassed by rotating recovery keys.
     */
    public function recoveryKeyEmailChangeSourceRateLimitPerPeriod(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.email_change_source_rate_limit_per_period',
            10,
            self::MIN_RATE_LIMIT,
            self::MAX_RATE_LIMIT,
        );
    }

    /**
     * Return how long all recovery attempts from one source remain counted.
     */
    public function recoveryKeyEmailChangeSourceRateLimitDecaySeconds(): int
    {
        return $this->normalizedInteger(
            'accounts.recovery_key.email_change_source_rate_limit_decay_seconds',
            3600,
            self::MIN_RATE_LIMIT_DECAY_SECONDS,
            self::MAX_RATE_LIMIT_DECAY_SECONDS,
        );
    }

    /**
     * Normalize numeric auth configuration so invalid environment values cannot weaken protection.
     */
    private function normalizedInteger(string $configKey, int $defaultValue, int $minimumValue, int $maximumValue): int
    {
        $configuredValue = $this->config->get($configKey);

        if (! is_numeric($configuredValue)) {
            return $defaultValue;
        }

        $normalizedValue = (int) $configuredValue;

        return min(max($normalizedValue, $minimumValue), $maximumValue);
    }
}
