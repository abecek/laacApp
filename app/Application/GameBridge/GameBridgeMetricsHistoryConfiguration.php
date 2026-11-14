<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameDriver\GameDriverConfiguration;

final readonly class GameBridgeMetricsHistoryConfiguration
{
    public function __construct(private GameDriverConfiguration $driver) {}

    public function enabled(): bool
    {
        return filter_var(config('game-bridge-metrics.enabled'), FILTER_VALIDATE_BOOL);
    }

    public function retentionDays(): int
    {
        return max(1, min(365, (int) config('game-bridge-metrics.retention_days', 7)));
    }

    /** Keep every history query and collector status scoped to the active source adapter. */
    public function scope(): string
    {
        return hash('sha256', implode("\0", [
            $this->driver->serverKey(), $this->driver->activeDriverKey(), $this->driver->profile(),
        ]));
    }
}
