<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnexpectedValueException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Exception imports describe deferred streaming failures. */
final readonly class ExportGameBridgeMetrics
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private DatabaseManager $database,
        private GameBridgeMetricsHistoryConfiguration $configuration,
        private GameBridgeMetricSample $samples,
    ) {}

    /**
     * Export full source reports, not chart buckets; freeze UTC bounds/scope before Livewire consumes the stream.
     *
     * @throws AuthorizationException If technical status access is absent or revoked.
     * @throws ValidationException If the requested period or format is unsupported.
     * @throws QueryException If streaming local history fails.
     * @throws JsonException If a stored report is invalid JSON or cannot be encoded.
     * @throws GameBridgeException If a stored numeric report fails validation.
     * @throws UnexpectedValueException If a stored report is not an object/array.
     * @throws RuntimeException If the CSV output stream cannot be opened or written.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Laravel's validation exception factory preserves field-level errors.
     */
    public function download(string $range, string $format): StreamedResponse
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::SystemStatusView)) {
            throw new AuthorizationException;
        }
        if (! isset(ReadGameBridgeMetricsHistory::RANGES[$range])) {
            throw ValidationException::withMessages(['range' => 'Select a supported metrics period.']);
        }
        if (! in_array($format, ['json', 'csv'], true)) {
            throw ValidationException::withMessages(['format' => 'Select JSON or CSV.']);
        }
        $end = now()->timestamp;
        $start = $end - ReadGameBridgeMetricsHistory::RANGES[$range];
        $scope = $this->configuration->scope();
        $filename = 'game-bridge-metrics-'.$range.'-'.gmdate('Ymd-His', $end).'.'.$format;

        return response()->streamDownload(function () use ($start, $end, $scope, $range, $format): void {
            $rows = $this->rows($scope, $start, $end);
            if ($format === 'csv') {
                $this->csv($rows);

                return;
            }
            echo '{"metadata":'.json_encode([
                'format_version' => 1, 'range' => $range, 'timezone' => 'UTC', 'scope_hash' => $scope,
                'from' => gmdate('Y-m-d\TH:i:s\Z', $start), 'to' => gmdate('Y-m-d\TH:i:s\Z', $end),
                'exported_at' => gmdate('Y-m-d\TH:i:s\Z', $end), 'aggregation' => 'none',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).',"samples":[';
            $count = 0;
            foreach ($rows as $row) {
                echo ($count++ === 0 ? '' : ',').json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            }
            echo '],"sample_count":'.$count.'}';
        }, $filename, [
            'Content-Type' => $format === 'json' ? 'application/json; charset=UTF-8' : 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Read only the active source's local samples in the same checked-at interval as the charts.
     *
     * @return Generator<int, array<string, mixed>>
     *
     * @throws QueryException If local history cannot be queried.
     * @throws JsonException If persisted JSON is malformed.
     * @throws GameBridgeException If persisted counters/handler metrics are malformed.
     * @throws UnexpectedValueException If the persisted report is not an array.
     */
    private function rows(string $scope, int $start, int $end): Generator
    {
        $rows = $this->database->connection('app')->table('game_bridge_metric_samples')
            ->where('scope_hash', $scope)->whereBetween('checked_at', [$start, $end])
            ->orderBy('checked_at')->orderBy('id')->cursor();
        foreach ($rows as $row) {
            $data = json_decode($row->metrics, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                throw new UnexpectedValueException('Invalid stored bridge metric sample.');
            }
            yield [
                'id' => (int) $row->id, 'server_key' => $row->server_key, 'driver_key' => $row->driver_key,
                'driver_profile' => $row->driver_profile, 'checked_at' => (int) $row->checked_at,
                'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z', (int) $row->checked_at),
                'collected_at_utc' => str_replace(' ', 'T', (string) $row->collected_at).'Z',
                'instance_start_ms' => (int) $row->instance_start_ms,
                'metrics' => $this->samples->validate($data),
            ];
        }
    }

    /**
     * Flatten numeric metrics into stable columns; retain per-handler detail in one JSON cell.
     *
     * @param  Generator<int, array<string, mixed>>  $rows
     *
     * @throws RuntimeException If writing the CSV fails.
     * @throws JsonException If handler metrics cannot be encoded or a stored report is malformed.
     * @throws QueryException If deferred iteration fails.
     * @throws GameBridgeException If deferred numeric validation fails.
     * @throws UnexpectedValueException If a deferred stored report is not an array.
     */
    private function csv(Generator $rows): void
    {
        $stream = fopen('php://output', 'wb');
        if ($stream === false) {
            throw new RuntimeException('Cannot open metrics CSV output.');
        }
        try {
            $columns = ['id', 'server_key', 'driver_key', 'driver_profile', 'checked_at', 'checked_at_utc',
                'collected_at_utc', 'instance_start_ms'];
            $this->writeCsv($stream, [...$columns, 'report_interval_seconds', ...GameBridgeMetricSample::FIELDS,
                'handlers_json']);
            foreach ($rows as $row) {
                $cells = [];
                foreach ($columns as $column) {
                    $cells[] = $row[$column];
                }
                $cells[] = $row['metrics']['report_interval_seconds'];
                foreach (GameBridgeMetricSample::FIELDS as $field) {
                    $cells[] = $row['metrics'][$field];
                }
                $cells[] = json_encode($row['metrics']['handlers'], JSON_THROW_ON_ERROR);
                $this->writeCsv($stream, $cells);
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * Prevent spreadsheet formula interpretation of string identifiers; numeric counters remain numeric cells.
     *
     * @param  resource  $stream
     * @param  list<mixed>  $cells
     *
     * @throws RuntimeException If the output stream cannot be written.
     */
    private function writeCsv($stream, array $cells): void
    {
        $cells = array_map(static fn (mixed $value): mixed => is_string($value)
            && preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/', $value) ? "'".$value : $value, $cells);
        if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
            throw new RuntimeException('Cannot write metrics CSV output.');
        }
    }
}
