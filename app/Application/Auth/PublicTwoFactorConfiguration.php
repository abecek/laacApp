<?php

declare(strict_types=1);

namespace App\Application\Auth;

use InvalidArgumentException;

/**
 * @SuppressWarnings("PHPMD.CyclomaticComplexity")
 * @SuppressWarnings("PHPMD.NPathComplexity")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final class PublicTwoFactorConfiguration
{
    public function enabled(): bool
    {
        return (bool) config('public-two-factor.enabled', true);
    }

    public function required(): bool
    {
        return $this->enabled() && (bool) config('public-two-factor.required', false);
    }

    public function issuer(): string
    {
        return trim((string) config('public-two-factor.issuer'));
    }

    public function recoveryCodeCount(): int
    {
        return (int) config('public-two-factor.recovery_code_count', 10);
    }

    public function codeWindow(): int
    {
        return (int) config('public-two-factor.code_window', 1);
    }

    public function challengeTtlMinutes(): int
    {
        return (int) config('public-two-factor.challenge_ttl_minutes', 5);
    }

    public function challengeAttempts(): int
    {
        return (int) config('public-two-factor.challenge_attempts', 5);
    }

    public function resetAttempts(): int
    {
        return (int) config('public-two-factor.reset_attempts', 5);
    }

    public function resetDecaySeconds(): int
    {
        return (int) config('public-two-factor.reset_decay_seconds', 3600);
    }

    public function resetDelayMinutes(): int
    {
        return (int) config('public-two-factor.reset_delay_minutes', 15);
    }

    public function resetSchedule(): string
    {
        return trim((string) config('public-two-factor.reset_schedule', '* * * * *'));
    }

    public function resetBatchSize(): int
    {
        return (int) config('public-two-factor.reset_batch_size', 100);
    }

    public function ensureIsValid(): void
    {
        if (! $this->enabled()) {
            return;
        }

        if ($this->issuer() === '' || mb_strlen($this->issuer()) > 80) {
            throw new InvalidArgumentException(
                'PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ISSUER must contain between 1 and 80 characters.',
            );
        }

        if (! in_array($this->recoveryCodeCount(), range(6, 20), true)) {
            throw new InvalidArgumentException(
                'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RECOVERY_CODE_COUNT must be between 6 and 20.',
            );
        }

        if (! in_array($this->codeWindow(), range(0, 2), true)) {
            throw new InvalidArgumentException(
                'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_TOTP_STEP_TOLERANCE must be between 0 and 2.',
            );
        }

        if (! in_array($this->challengeTtlMinutes(), range(1, 30), true)) {
            throw new InvalidArgumentException('PUBLIC_TWO_FACTOR_CHALLENGE_TTL_MINUTES must be between 1 and 30.');
        }

        if (! in_array($this->challengeAttempts(), range(1, 20), true)) {
            throw new InvalidArgumentException(
                'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_ATTEMPTS must be between 1 and 20.',
            );
        }

        if (! in_array($this->resetAttempts(), range(1, 20), true)) {
            throw new InvalidArgumentException(
                'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_LIMIT must be between 1 and 20.',
            );
        }

        if (! in_array($this->resetDecaySeconds(), range(60, 86400), true)) {
            throw new InvalidArgumentException('PUBLIC_TWO_FACTOR_RESET_DECAY_SECONDS must be between 60 and 86400.');
        }

        if (! in_array($this->resetDelayMinutes(), range(5, 1440), true)) {
            throw new InvalidArgumentException('PUBLIC_TWO_FACTOR_RESET_DELAY_MINUTES must be between 5 and 1440.');
        }

        if ($this->resetSchedule() === '' || mb_strlen($this->resetSchedule()) > 100) {
            throw new InvalidArgumentException(
                'PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_SCHEDULE must contain a cron expression.',
            );
        }

        if (! in_array($this->resetBatchSize(), range(1, 1000), true)) {
            throw new InvalidArgumentException('PUBLIC_TWO_FACTOR_RESET_BATCH_SIZE must be between 1 and 1000.');
        }
    }
}
