<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Deletion;

use Cron\CronExpression;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class CharacterDeletionConfiguration
{
    public function __construct(private Repository $config) {}

    public function enabled(): bool
    {
        return $this->config->get('game-character-deletion.enabled') === true;
    }

    /** @throws InvalidArgumentException If delay is not a supported positive hour count. */
    public function hours(): int
    {
        return $this->integer('delay_hours', 8760);
    }

    /** @throws InvalidArgumentException If the configured rate limit is invalid. */
    public function attempts(): int
    {
        return $this->integer('requests_per_minute', 60);
    }

    /** @throws InvalidArgumentException If the batch bound is invalid. */
    public function batchSize(): int
    {
        return $this->integer('batch_size', 1000);
    }

    /**
     * @throws InvalidArgumentException If the worker schedule is invalid.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function schedule(): string
    {
        $value = $this->config->get('game-character-deletion.schedule');
        if (! is_string($value) || ! CronExpression::isValidExpression($value)) {
            throw new InvalidArgumentException('Character deletion schedule must be a cron expression.');
        }

        return $value;
    }

    /** @throws InvalidArgumentException If the setting is outside its safe integer bound. */
    private function integer(string $key, int $maximum): int
    {
        $value = filter_var($this->config->get('game-character-deletion.'.$key), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => $maximum]]);
        if (! is_int($value)) {
            throw new InvalidArgumentException('Invalid character deletion setting: '.$key);
        }

        return $value;
    }
}
