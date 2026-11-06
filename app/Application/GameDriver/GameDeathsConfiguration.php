<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use Cron\CronExpression;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class GameDeathsConfiguration
{
    public const int PER_CHARACTER_HISTORY = 20;

    public const int MAXIMUM_SNAPSHOT_ROWS = 250_000;

    public const int MAXIMUM_GLOBAL_WINDOW = 10_000;

    public const int PAGE_SIZE = 50;

    public function __construct(private Repository $config) {}

    /** @throws InvalidArgumentException When a configured death setting is invalid. */
    public function ensureIsValid(): void
    {
        $this->snapshotLimit();
        $this->profileLimit();
        $this->syncEnabled();
        $this->schedule();
    }

    /** @throws InvalidArgumentException When the global window is outside its supported bounds. */
    public function snapshotLimit(): int
    {
        return $this->integer('snapshot_limit', 1000, self::MAXIMUM_GLOBAL_WINDOW);
    }

    /** @throws InvalidArgumentException When the profile display limit exceeds retained history. */
    public function profileLimit(): int
    {
        return $this->integer('profile_limit', 8, self::PER_CHARACTER_HISTORY);
    }

    /** @throws InvalidArgumentException When the scheduler flag is not a boolean. */
    public function syncEnabled(): bool
    {
        $value = filter_var($this->config->get('game-deaths.sync_enabled', true), FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE);
        if (! is_bool($value)) {
            throw new InvalidArgumentException('The death synchronization enabled flag must be a boolean.');
        }

        return $value;
    }

    /**
     * Validate the operator-owned cron expression even when scheduling is disabled.
     *
     * @throws InvalidArgumentException When the expression is invalid.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function schedule(): string
    {
        $value = $this->config->get('game-deaths.sync_schedule', '*/5 * * * *');
        if (! is_string($value) || ! CronExpression::isValidExpression($value)) {
            throw new InvalidArgumentException('The death synchronization schedule must be a valid cron expression.');
        }

        return $value;
    }

    /** @throws InvalidArgumentException When a numeric setting is invalid. */
    private function integer(string $key, int $default, int $maximum): int
    {
        $value = filter_var($this->config->get('game-deaths.'.$key, $default), FILTER_VALIDATE_INT);
        if (! is_int($value) || $value < 1 || $value > $maximum) {
            throw new InvalidArgumentException("Death configuration [{$key}] must be between 1 and {$maximum}.");
        }

        return $value;
    }
}
