<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use Cron\CronExpression;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class GameAccountConfiguration
{
    public function __construct(
        private Repository $config,
        private GameAccountReconstructionConfiguration $reconstruction,
    ) {}

    public function enabled(): bool
    {
        return $this->boolean('game-account.enabled');
    }

    /** Decide whether newly provisioned engine credentials stay unusable until LAAC verifies the email address. */
    public function blockUnverifiedLogin(): bool
    {
        return $this->boolean('game-account.block_unverified_login');
    }

    public function runtimeConnectionName(): string
    {
        $connection = $this->string('game-account.runtime_connection_name');

        if ($connection === '') {
            throw new InvalidArgumentException('The game-account runtime connection name must be configured.');
        }

        if ($this->enabled() && $this->string("database.connections.{$connection}.username") === '') {
            throw new InvalidArgumentException(
                'GAME_DB_RUNTIME_USERNAME must be configured when game-account integration is enabled.',
            );
        }

        return $connection;
    }

    public function reconciliationEnabled(): bool
    {
        return $this->boolean('game-account.reconciliation.enabled');
    }

    public function provisioningPreparedTimeoutSeconds(): int
    {
        return $this->integer('game-account.provisioning_prepared_timeout_seconds', 5, 3600);
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function reconciliationSchedule(): string
    {
        $schedule = $this->string('game-account.reconciliation.schedule');

        if ($schedule === '' || ! CronExpression::isValidExpression($schedule)) {
            throw new InvalidArgumentException('The game-account reconciliation schedule must be a valid cron expression.');
        }

        return $schedule;
    }

    public function reconciliationBatchSize(): int
    {
        $value = filter_var($this->config->get('game-account.reconciliation.batch_size'), FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < 1 || $value > 1000) {
            throw new InvalidArgumentException('Game-account reconciliation batch size must be between 1 and 1000.');
        }

        return $value;
    }

    /** Validate local settings during bootstrap, including when the game database is not configured yet. */
    public function validateSettings(): void
    {
        $this->enabled();
        $this->blockUnverifiedLogin();
        $this->reconciliationEnabled();
        $this->provisioningPreparedTimeoutSeconds();
        $this->reconciliationSchedule();
        $this->reconciliationBatchSize();
        $this->reconstruction->ensureIsValid();
    }

    /** Include runtime readiness in operator diagnostics. */
    public function ensureIsValid(): void
    {
        $this->validateSettings();
        if ($this->enabled()) {
            $this->runtimeConnectionName();
        }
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
