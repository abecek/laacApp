<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeMetricsInterface;
use App\Application\GameDriver\GameDriverConfiguration;
use Throwable;

final readonly class ReadGameBridgeMetrics
{
    public function __construct(private GameBridgeConnection $bridge, private GameDriverConfiguration $configuration) {}

    /** Explicit probe only; missing/stale measurements must not be presented as healthy zeroes. */
    public function read(): string
    {
        try {
            $transport = $this->bridge->transport();
            $data = $transport instanceof GameBridgeMetricsInterface
                ? $transport->metrics($this->configuration->serverKey(), $this->configuration->profile()) : null;
            if ($data === null) {
                return 'Metrics unavailable; install SQL 009 and current Lua.';
            }
            $age = time() - (int) ($data['checked_at'] ?? 0);
            $interval = max(1, min(3600, (int) ($data['report_interval_seconds'] ?? 60)));
            if ($age < -5 || $age > max(180, $interval * 3)) {
                return 'Metrics stale; no current workload assessment is available.';
            }
            $fields = ['pending', 'security', 'business', 'notifications', 'oldest_seconds', 'expired', 'attempts',
                'applied_last_60s', 'rejected_last_60s',
                'tick_avg_ms', 'tick_max_ms', 'handler_avg_ms', 'handler_max_ms', 'exhausted', 'interval_max_ms'];
            $parts = [];
            foreach ($fields as $field) {
                $value = $data[$field] ?? null;
                if (! is_numeric($value) || $value < 0) {
                    return 'Metrics malformed; no current workload assessment is available.';
                }
                $parts[] = $field.'='.(int) $value;
            }

            return $this->warning($data).'Metrics ('.$age.'s old): '.implode('; ', $parts);
        } catch (Throwable) {
            return 'Metrics unavailable; check SQL 009 installation and source grants.';
        }
    }

    /** @param array<string, mixed> $data Validated numeric sample; warnings are operational starting points. */
    private function warning(array $data): string
    {
        $warning = (int) $data['oldest_seconds'] > 60 || (int) $data['exhausted'] > 0
            || (int) $data['handler_max_ms'] > 20 || (int) $data['tick_max_ms'] > 50;

        return $warning ? 'Warning — ' : '';
    }
}
