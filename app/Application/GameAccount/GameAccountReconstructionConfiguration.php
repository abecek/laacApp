<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use Cron\CronExpression;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Bounded configuration for importing and reconstructing pre-existing engine accounts.
 *
 * This is a separate reader rather than more accessors on GameAccountConfiguration: reconstruction has
 * its own operational lifecycle, and folding its settings into the general account configuration pushed
 * that class past its maintainability budget. Each per-class validation helper mirrors the convention
 * already used by the other configuration readers.
 */
final readonly class GameAccountReconstructionConfiguration
{
    public function __construct(private Repository $config) {}

    /**
     * Decide whether the scheduled link queue may run.
     *
     * Import stays a manual command regardless: an operator reviews conflicts before any player is
     * contacted, so delivery is the only part behind this switch.
     */
    public function enabled(): bool
    {
        return $this->boolean('game-account.reconstruction.enabled');
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function schedule(): string
    {
        $schedule = $this->string('game-account.reconstruction.schedule');

        if ($schedule === '' || ! CronExpression::isValidExpression($schedule)) {
            throw new InvalidArgumentException(
                'The game-account reconstruction schedule must be a valid cron expression.',
            );
        }

        return $schedule;
    }

    /** Bound how long one import sweep may hold its exclusive lock. */
    public function lockSeconds(): int
    {
        return $this->integer('game-account.reconstruction.lock_seconds', 30, 86400);
    }

    /** Bound how many accounts a single enumeration page may request from the live game database. */
    public function importBatchSize(): int
    {
        return $this->integer('game-account.reconstruction.import_batch_size', 1, 5000);
    }

    public function sendBatchSize(): int
    {
        return $this->integer('game-account.reconstruction.send_batch_size', 1, 1000);
    }

    /** Cap repeated delivery so an undeliverable address cannot be mailed forever. */
    public function maxSendAttempts(): int
    {
        return $this->integer('game-account.reconstruction.max_send_attempts', 1, 20);
    }

    /**
     * Bound how long one reconstruction link stays usable.
     *
     * A link grants an immediately active identity and overwrites the engine password, so this window is
     * the main control over a stale or recycled address being used by somebody else.
     */
    public function tokenTtlHours(): int
    {
        return $this->integer('game-account.reconstruction.token_ttl_hours', 1, 720);
    }

    /** Bound when an abandoned completion claim may be recovered by a later request. */
    public function completionPreparedTimeoutSeconds(): int
    {
        return $this->integer(
            'game-account.reconstruction.completion_prepared_timeout_seconds',
            30,
            86400,
        );
    }

    /** Validate every setting during bootstrap, including while delivery is dormant. */
    public function ensureIsValid(): void
    {
        $this->enabled();
        $this->schedule();
        $this->lockSeconds();
        $this->importBatchSize();
        $this->sendBatchSize();
        $this->maxSendAttempts();
        $this->tokenTtlHours();
        $this->completionPreparedTimeoutSeconds();
    }

    private function boolean(string $key): bool
    {
        $value = filter_var($this->config->get($key), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        if (! is_bool($value)) {
            throw new InvalidArgumentException("Configuration [{$key}] must be true or false.");
        }

        return $value;
    }

    private function string(string $key): string
    {
        $value = $this->config->get($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function integer(string $key, int $minimum, int $maximum): int
    {
        $value = filter_var($this->config->get($key), FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException("Configuration [{$key}] must be between {$minimum} and {$maximum}.");
        }

        return $value;
    }
}
