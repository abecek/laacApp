<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameDriver\GameDriverConfiguration;
use Throwable;

/** Explicit administrator probe; ordinary System Status rendering must not open the game database. */
final readonly class ReadGameBridgeStatus
{
    public function __construct(
        private GameBridgeConnection $bridge,
        private GameDriverConfiguration $configuration,
        private ReadGameBridgeMetrics $metrics,
    ) {}

    /** @return array{ready: bool, description: string} Safe display data; technical exceptions are reported only. */
    public function read(): array
    {
        if (! filter_var(config('game-bridge.enabled'), FILTER_VALIDATE_BOOL)) {
            return ['ready' => false, 'description' => 'Game bridge is disabled. Set GAME_BRIDGE_ENABLED=true '
                .'and refresh the configuration cache to enable it. No TFS connection was attempted.'];
        }
        try {
            $status = $this->bridge->transport()->status($this->configuration->serverKey());
            if ($status === null || $status['protocol'] !== 1 || $status['profile'] !== $this->configuration->profile()
                || $status['checkedAt'] < time() - max(5, min(300, (int) config('game-bridge.stale_after_seconds', 15)))
                || $status['checkedAt'] > time() + 5) {
                return ['ready' => false, 'description' => 'No fresh compatible consumer heartbeat.'];
            }

            $checkedAt = gmdate('Y-m-d H:i:s', $status['checkedAt']);
            $operations = implode(', ', $status['capabilities']);

            return ['ready' => true, 'description' => 'Protocol 1; last contact: '
                .$checkedAt.' UTC; operations: '.$operations.'. '.$this->metrics->read()];
        } catch (Throwable $exception) {
            report($exception);

            return ['ready' => false, 'description' => 'Bridge unavailable. Check configuration and application logs.'];
        }
    }
}
