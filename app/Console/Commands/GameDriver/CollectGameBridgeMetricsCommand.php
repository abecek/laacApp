<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameBridge\CollectGameBridgeMetrics;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use JsonException;

final class CollectGameBridgeMetricsCommand extends Command
{
    protected $signature = 'game:bridge:collect-metrics';

    protected $description = 'Collect one deduplicated game bridge metrics snapshot into local history';

    /**
     * Telemetry outages produce a diagnostic, never a business command or a success claim about the bridge.
     *
     * @throws QueryException If the application history database cannot be written.
     * @throws JsonException If a validated numeric report unexpectedly cannot be encoded.
     */
    public function handle(CollectGameBridgeMetrics $collector): int
    {
        $state = $collector->run();
        $this->line('Bridge metrics: '.$state.'.');

        return in_array($state, ['unavailable', 'stale'], true) ? self::FAILURE : self::SUCCESS;
    }
}
