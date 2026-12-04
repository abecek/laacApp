<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use Cron\CronExpression;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Keep the complete game-driver configuration boundary cohesive and validated in one place.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final readonly class GameDriverConfiguration
{
    public function __construct(private Repository $config) {}

    public function activeDriverKey(): string
    {
        if ($this->config->get('game-driver.driver') === null) {
            return 'null';
        }

        return $this->string('game-driver.driver', 'null');
    }

    public function profile(): string
    {
        return $this->string('game-driver.profile', 'auto');
    }

    public function serverKey(): string
    {
        return $this->string('game-driver.server_key', 'primary');
    }

    public function batchSize(): int
    {
        return $this->integer('game-driver.sync.batch_size', 1, 5_000);
    }

    /** @return array{server_key: string, driver_key: string, driver_profile: string} Local game record identity. */
    public function scope(): array
    {
        return [
            'server_key' => $this->serverKey(),
            'driver_key' => $this->activeDriverKey(),
            'driver_profile' => $this->profile(),
        ];
    }

    public function lockSeconds(): int
    {
        return $this->integer('game-driver.sync.lock_seconds', 30, 86_400);
    }

    public function characterBulkEnabled(): bool
    {
        return $this->boolean('game-driver.sync.characters.bulk.enabled');
    }

    public function characterBulkSchedule(): string
    {
        return $this->schedule('game-driver.sync.characters.bulk.schedule');
    }

    public function characterDeltaEnabled(): bool
    {
        return $this->boolean('game-driver.sync.characters.delta.enabled');
    }

    public function characterDeltaSchedule(): string
    {
        return $this->schedule('game-driver.sync.characters.delta.schedule');
    }

    public function onlineEnabled(): bool
    {
        return $this->boolean('game-driver.sync.online.enabled');
    }

    public function onlineSchedule(): string
    {
        return $this->schedule('game-driver.sync.online.schedule');
    }

    /** Validate driver selection and scheduler bounds before an integration operation starts. */
    public function ensureIsValid(): void
    {
        $this->identifier($this->activeDriverKey(), 'GAME_DRIVER');
        $this->identifier($this->profile(), 'GAME_DRIVER_PROFILE');
        $this->identifier($this->serverKey(), 'GAME_SERVER_KEY');
        $this->batchSize();
        $this->lockSeconds();

        if ($this->characterBulkEnabled()) {
            $this->characterBulkSchedule();
        }

        if ($this->characterDeltaEnabled()) {
            $this->characterDeltaSchedule();
        }

        if ($this->onlineEnabled()) {
            $this->onlineSchedule();
        }
    }

    private function string(string $key, string $default): string
    {
        $value = $this->config->get($key, $default);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function boolean(string $key): bool
    {
        $value = filter_var(
            $this->config->get($key, false),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );

        if (! is_bool($value)) {
            throw new InvalidArgumentException("Configuration [{$key}] must be a boolean value.");
        }

        return $value;
    }

    private function integer(string $key, int $minimum, int $maximum): int
    {
        $value = filter_var($this->config->get($key), FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException("Configuration [{$key}] must be between {$minimum} and {$maximum}.");
        }

        return $value;
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    private function schedule(string $key): string
    {
        $schedule = $this->string($key, '');

        if ($schedule === '' || ! CronExpression::isValidExpression($schedule)) {
            throw new InvalidArgumentException("Configuration [{$key}] must be a valid cron expression.");
        }

        return $schedule;
    }

    private function identifier(string $value, string $label): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $value) !== 1) {
            throw new InvalidArgumentException("{$label} must be a lowercase driver identifier.");
        }
    }
}
