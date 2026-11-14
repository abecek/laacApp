<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Domain\GameBridge\GameBridgeException;

final class GameBridgeMetricSample
{
    public const array FIELDS = [
        'pending', 'security', 'business', 'notifications', 'oldest_seconds', 'expired', 'attempts',
        'applied_last_60s', 'rejected_last_60s', 'tick_avg_ms', 'tick_max_ms', 'handler_avg_ms',
        'handler_max_ms', 'exhausted', 'interval_max_ms', 'ticks', 'tick_ms', 'handler_ms',
    ];

    /**
     * Validate the numeric report before persistence or presentation; older reports default to a 60-second interval.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws GameBridgeException If the report contains invalid timestamps, counters or handler measurements.
     */
    public function validate(array $data): array
    {
        $validated = [];
        foreach ([...self::FIELDS, 'checked_at', 'instance_start_ms'] as $field) {
            if (! $this->isNumber($data[$field] ?? null)) {
                throw new GameBridgeException('Malformed bridge metrics: '.$field.'.');
            }
            $validated[$field] = (int) $data[$field];
        }
        $interval = $data['report_interval_seconds'] ?? 60;
        if (! $this->isNumber($interval) || $interval < 1 || $interval > 3600 || $data['checked_at'] < 1) {
            throw new GameBridgeException('Malformed bridge metrics interval or timestamp.');
        }

        return [...$validated, 'handlers' => $this->validateHandlers($data['handlers'] ?? []),
            'report_interval_seconds' => (int) $interval];
    }

    /** Allow reporting jitter without declaring a five-minute report stale after three minutes. */
    public function isFresh(int $checkedAt, int $interval, int $now): bool
    {
        return $checkedAt <= $now + 5 && $checkedAt >= $now - max(180, $interval * 3);
    }

    /**
     * Retain only bounded numeric handler measurements, never arbitrary metadata or payload content.
     *
     * @return array<string, array<string, int>>
     *
     * @throws GameBridgeException If handler names, cardinality or counters are invalid.
     */
    private function validateHandlers(mixed $data): array
    {
        if (! is_array($data) || count($data) > 100) {
            throw new GameBridgeException('Malformed bridge handler metrics.');
        }
        $handlers = [];
        foreach ($data as $name => $handler) {
            if (! is_string($name) || ! preg_match('/^[a-z0-9_.-]{1,64}$/D', $name) || ! is_array($handler)) {
                throw new GameBridgeException('Malformed bridge handler metrics.');
            }
            foreach (['attempts', 'total_ms', 'max_ms'] as $field) {
                if (! $this->isNumber($handler[$field] ?? null)) {
                    throw new GameBridgeException('Malformed bridge handler measurements.');
                }
                $handlers[$name][$field] = (int) $handler[$field];
            }
        }

        return $handlers;
    }

    /** Counters must be finite nonnegative integers safe for JSON, SQL and chart calculations. */
    private function isNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value)
            && $value >= 0 && $value <= 9007199254740991 && floor((float) $value) === (float) $value;
    }
}
