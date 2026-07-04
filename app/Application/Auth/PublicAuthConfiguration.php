<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class PublicAuthConfiguration
{
    private const int MIN_TOKEN_TTL_MINUTES = 5;

    private const int MAX_TOKEN_TTL_MINUTES = 10_080;

    private const int MIN_RATE_LIMIT = 1;

    private const int MAX_RATE_LIMIT = 60;

    private const int MIN_COOLDOWN_SECONDS = 0;

    private const int MAX_COOLDOWN_SECONDS = 3_600;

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
