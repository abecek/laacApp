<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Validate bounded retention for the anonymous-input security operations log.
 */
final readonly class SecurityOperationsLogConfiguration
{
    public function __construct(
        private Repository $config,
    ) {}

    /**
     * Return the number of daily security log files retained by Monolog.
     */
    public function retentionDays(): int
    {
        $configured = $this->config->get('logging.security_operations_log_retention_days', 14);
        $days = filter_var($configured, FILTER_VALIDATE_INT);

        if ($days === false || $days < 1 || $days > 3_650) {
            throw new InvalidArgumentException(
                'SECURITY_OPERATIONS_LOG_RETENTION_DAYS must be an integer between 1 and 3650.',
            );
        }

        return $days;
    }

    /**
     * Fail application bootstrap instead of silently accepting ineffective retention.
     */
    public function ensureIsValid(): void
    {
        $this->retentionDays();
    }
}
