<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;

final readonly class PruneGameBridgeMetrics
{
    public function __construct(
        private DatabaseManager $database,
        private GameBridgeMetricsHistoryConfiguration $configuration,
    ) {}

    /**
     * Bound cleanup to ten batches of 1,000 rows; a larger backlog drains over subsequent daily passes.
     *
     * @throws QueryException If local history cannot be read or deleted.
     */
    public function run(): void
    {
        $cutoff = now('UTC')->subDays($this->configuration->retentionDays());
        $table = $this->database->connection('app')->table('game_bridge_metric_samples');
        for ($batch = 0; $batch < 10; $batch++) {
            $ids = (clone $table)->where('collected_at', '<', $cutoff)->orderBy('id')->limit(1000)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }
            (clone $table)->whereIn('id', $ids)->delete();
        }
    }
}
