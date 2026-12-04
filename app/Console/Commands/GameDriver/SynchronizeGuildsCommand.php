<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Console\Command;

final class SynchronizeGuildsCommand extends Command
{
    protected $signature = 'game:sync:guilds {--dry-run : Validate source data without persisting changes}';

    protected $description = 'Publish a complete profile-owned guilds snapshot to LAAC';

    /** Leave state changes and failure handling to the shared synchronization use case. */
    public function handle(SynchronizeGuilds $sync): int
    {
        $result = $sync->synchronize(GameSyncDataset::Guilds, (bool) $this->option('dry-run'));
        $this->line($result->message);

        return $result->status === GameSyncStatus::Completed ? self::SUCCESS : self::FAILURE;
    }
}
