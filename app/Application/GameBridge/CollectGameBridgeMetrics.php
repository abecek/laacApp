<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeMetricsInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use JsonException;

final readonly class CollectGameBridgeMetrics
{
    public function __construct(
        private GameBridgeConnection $bridge,
        private GameDriverConfiguration $driver,
        private GameBridgeMetricsHistoryConfiguration $configuration,
        private GameBridgeMetricSample $samples,
        private DatabaseManager $database,
        private Repository $cache,
    ) {}

    /**
     * Read one published source row, never the command queue; failed telemetry cannot modify business operations.
     *
     * @throws QueryException If local history cannot be persisted.
     * @throws JsonException If the validated report unexpectedly cannot be encoded for storage.
     */
    public function run(): string
    {
        if (! $this->configuration->enabled() || ! config('game-bridge.enabled')) {
            return 'disabled';
        }
        try {
            $transport = $this->bridge->transport();
            if (! $transport instanceof GameBridgeMetricsInterface) {
                return $this->status('unsupported');
            }
            $data = $transport->metrics($this->driver->serverKey(), $this->driver->profile());
            if ($data === null) {
                return $this->status('unavailable');
            }
            $data = $this->samples->validate($data);
        } catch (GameBridgeException|GameDriverOperationException) {
            return $this->status('unavailable');
        }
        if (! $this->samples->isFresh($data['checked_at'], $data['report_interval_seconds'], now()->timestamp)) {
            return $this->status('stale');
        }
        $inserted = $this->database->connection('app')->table('game_bridge_metric_samples')->insertOrIgnore([
            'scope_hash' => $this->configuration->scope(),
            'server_key' => $this->driver->serverKey(),
            'driver_key' => $this->driver->activeDriverKey(),
            'driver_profile' => $this->driver->profile(),
            'checked_at' => $data['checked_at'],
            'instance_start_ms' => $data['instance_start_ms'],
            'collected_at' => now('UTC'),
            'metrics' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);

        return $this->status($inserted > 0 ? 'collected' : 'unchanged');
    }

    /** Store bounded local diagnostics independently from source-side heartbeat availability. */
    private function status(string $status): string
    {
        $this->cache->put('bridge-metrics:'.$this->configuration->scope(), [
            'state' => $status, 'attempted_at' => now()->timestamp,
        ], now()->addDay());

        return $status;
    }
}
