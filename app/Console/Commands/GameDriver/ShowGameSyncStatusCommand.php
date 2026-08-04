<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\GameDriverConfiguration;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\GameDriver\GameSyncCheckpoint;
use App\Models\GameDriver\GameSyncRun;
use Illuminate\Console\Command;

final class ShowGameSyncStatusCommand extends Command
{
    protected $signature = 'game:sync:status';

    protected $description = 'Show sanitized synchronization checkpoints and recent run results.';

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    public function handle(GameDriverConfiguration $configuration): int
    {
        $serverKey = $configuration->serverKey();
        $rows = [];

        foreach (GameSyncDataset::cases() as $dataset) {
            $checkpoint = GameSyncCheckpoint::query()
                ->where('server_key', $serverKey)
                ->where('dataset', $dataset)
                ->first();
            $latestRun = GameSyncRun::query()
                ->where('server_key', $serverKey)
                ->where('dataset', $dataset)
                ->latest('started_at')
                ->first();
            $rows[] = [
                $dataset->value,
                $latestRun?->status->value ?? 'never run',
                $latestRun !== null && $latestRun->failure_category !== null
                    ? $latestRun->failure_category->value
                    : 'none',
                $checkpoint?->last_successful_sync_at?->toIso8601String() ?? 'never',
                $latestRun === null ? '0' : (string) $latestRun->items_read,
            ];
        }

        $this->table(['Dataset', 'Latest result', 'Failure', 'Last success', 'Items read'], $rows);

        return self::SUCCESS;
    }
}
