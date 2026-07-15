<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class AdminAuthConfiguration
{
    private const int MIN_LOGIN_HISTORY_RETENTION_DAYS = 1;

    private const int MAX_LOGIN_HISTORY_RETENTION_DAYS = 3650;

    private const int MIN_LOGIN_HISTORY_CLEANUP_BATCH_SIZE = 1;

    private const int MAX_LOGIN_HISTORY_CLEANUP_BATCH_SIZE = 10_000;

    public function __construct(
        private ConfigRepository $config,
    ) {}

    /**
     * Decide whether old admin login activity events should be deleted by the scheduled cleanup.
     */
    public function loginHistoryCleanupEnabled(): bool
    {
        return (bool) $this->config->get('accounts.admin_login_history.cleanup_enabled', true);
    }

    /**
     * Return how many days of admin login history should be retained.
     */
    public function loginHistoryRetentionDays(): int
    {
        return $this->normalizedInteger(
            'accounts.admin_login_history.retention_days',
            30,
            self::MIN_LOGIN_HISTORY_RETENTION_DAYS,
            self::MAX_LOGIN_HISTORY_RETENTION_DAYS,
        );
    }

    /**
     * Return the scheduler expression for admin login history cleanup.
     */
    public function loginHistoryCleanupSchedule(): string
    {
        $schedule = $this->config->get('accounts.admin_login_history.cleanup_schedule', '30 3 * * *');

        return is_string($schedule) && trim($schedule) !== '' ? trim($schedule) : '30 3 * * *';
    }

    /**
     * Return the maximum number of old admin login events deleted by one cleanup run.
     */
    public function loginHistoryCleanupBatchSize(): int
    {
        return $this->normalizedInteger(
            'accounts.admin_login_history.cleanup_batch_size',
            1000,
            self::MIN_LOGIN_HISTORY_CLEANUP_BATCH_SIZE,
            self::MAX_LOGIN_HISTORY_CLEANUP_BATCH_SIZE,
        );
    }

    /**
     * Normalize numeric admin-auth configuration so invalid environment values cannot weaken protection.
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
