<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use Cron\CronExpression;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use RuntimeException;

final readonly class ReadGameBridgeMetricsHistory
{
    public const array RANGES = ['1h' => 3600, '6h' => 21600, '24h' => 86400, '7d' => 604800];

    public const array SERIES = [
        'queue' => ['security', 'business', 'notifications'],
        'age' => ['oldest_seconds'],
        'duration' => ['tick_avg_ms', 'tick_max_ms', 'handler_avg_ms', 'handler_max_ms'],
        'work' => ['attempts', 'applied_last_60s', 'rejected_last_60s', 'exhausted'],
    ];

    public function __construct(
        private DatabaseManager $database,
        private GameBridgeMetricsHistoryConfiguration $configuration,
        private GameBridgeMetricSample $samples,
        private Repository $cache,
    ) {}

    /**
     * Local-only freshness and collector diagnostics; opening the page never resolves the game transport.
     *
     * @return array{enabled: bool, state: string, checked_at: int|null, collector: string}
     *
     * @throws QueryException If local history cannot be read.
     */
    public function status(): array
    {
        $latest = $this->database->connection('app')->table('game_bridge_metric_samples')
            ->where('scope_hash', $this->configuration->scope())->orderByDesc('checked_at')->first();
        $data = $latest ? json_decode($latest->metrics, true) : [];
        $checkedAt = $latest ? (int) $latest->checked_at : null;
        $fresh = $checkedAt !== null && $this->samples->isFresh(
            $checkedAt, (int) ($data['report_interval_seconds'] ?? 60), now()->timestamp,
        );
        $collector = $this->cache->get('bridge-metrics:'.$this->configuration->scope());

        return [
            'enabled' => $this->configuration->enabled() && (bool) config('game-bridge.enabled'),
            'state' => $checkedAt === null ? 'No samples' : ($fresh ? 'Current' : 'Stale'),
            'checked_at' => $checkedAt,
            'collector' => is_array($collector) ? (string) ($collector['state'] ?? 'unknown') : 'Not observed',
        ];
    }

    /**
     * Bound chart output to roughly 240 UTC buckets; gaps stay null and maxima survive downsampling.
     *
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     *
     * @throws QueryException If local history cannot be read.
     * @throws InvalidArgumentException If the collection cron expression is invalid.
     * @throws RuntimeException If the collection schedule has no calculable next execution.
     */
    public function chart(string $range, string $kind): array
    {
        $seconds = self::RANGES[$range] ?? self::RANGES['1h'];
        $fields = self::SERIES[$kind] ?? self::SERIES['queue'];
        $end = now()->timestamp;
        $start = $end - $seconds;
        $rows = $this->database->connection('app')->table('game_bridge_metric_samples')
            ->where('scope_hash', $this->configuration->scope())->whereBetween('checked_at', [$start, $end])
            ->orderBy('checked_at')->get(['checked_at', 'metrics']);
        $reports = $rows->map(fn (object $row): array => json_decode($row->metrics, true));
        $reportInterval = (int) ($reports->max('report_interval_seconds') ?? 60);
        $step = max(60, (int) ceil($seconds / 240), $reportInterval, $this->collectionInterval());
        $first = intdiv($start, $step);
        $buckets = [];
        foreach ($rows as $index => $row) {
            $bucket = intdiv((int) $row->checked_at, $step);
            $buckets[$bucket][] = $reports[$index];
        }
        $labels = $values = [];
        for ($bucket = $first; $bucket <= intdiv($end, $step); $bucket++) {
            $labels[] = gmdate('m-d H:i', $bucket * $step);
            foreach ($fields as $field) {
                $values[$field][] = $this->aggregate($buckets[$bucket] ?? [], $field);
            }
        }
        $colors = ['#f59e0b', '#38bdf8', '#34d399', '#f87171'];
        $datasets = [];
        foreach ($fields as $index => $field) {
            $datasets[] = [
                'label' => str_replace('_', ' ', $field), 'data' => $values[$field],
                'borderColor' => $colors[$index], 'pointRadius' => 2, 'spanGaps' => false,
            ];
        }

        return ['labels' => $labels, 'datasets' => $datasets];
    }

    /**
     * Respect collection cadence when representing gaps; this calculation never queries the source.
     *
     * @throws InvalidArgumentException If the cron expression is invalid.
     * @throws RuntimeException If no next execution can be calculated.
     */
    private function collectionInterval(): int
    {
        $cron = new CronExpression((string) config('game-bridge-metrics.schedule', '* * * * *'));
        $first = $cron->getNextRunDate();

        return min(86400, $cron->getNextRunDate($first)->getTimestamp() - $first->getTimestamp());
    }

    /**
     * Average durations by actual work counts; all other series show bucket peaks, never summed overlapping windows.
     *
     * @param  list<array<string, mixed>>  $reports
     */
    private function aggregate(array $reports, string $field): ?float
    {
        if ($reports === []) {
            return null;
        }
        if (in_array($field, ['tick_avg_ms', 'handler_avg_ms'], true)) {
            $count = $field === 'tick_avg_ms' ? 'ticks' : 'attempts';
            $total = $field === 'tick_avg_ms' ? 'tick_ms' : 'handler_ms';
            $weight = array_sum(array_column($reports, $count));

            return $weight > 0 ? round(array_sum(array_column($reports, $total)) / $weight, 2) : 0.0;
        }

        return (float) max(array_column($reports, $field));
    }
}
