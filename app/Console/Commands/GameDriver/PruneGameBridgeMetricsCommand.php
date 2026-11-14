<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameBridge\PruneGameBridgeMetrics;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

final class PruneGameBridgeMetricsCommand extends Command
{
    protected $signature = 'game:bridge:prune-metrics';

    protected $description = 'Prune expired local bridge metric samples in bounded batches';

    /**
     * Limit each pass to 10,000 rows; larger backlogs drain over subsequent scheduled runs.
     *
     * @throws QueryException If the local history database cannot be read or cleaned.
     */
    public function handle(PruneGameBridgeMetrics $pruner): int
    {
        $pruner->run();
        $this->info('Expired bridge metrics pruned.');

        return self::SUCCESS;
    }
}
