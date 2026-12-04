<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\Synchronization\SynchronizeGuilds;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Console\Command;

final class SynchronizeGuildWarsCommand extends Command
{
    protected $signature = 'game:sync:guild-wars {--dry-run : Validate source data without persisting changes}';

    protected $description = 'Publish a complete profile-owned guild-wars snapshot to LAAC';

    /** Leave state changes and failure handling to the shared synchronization use case. */
    public function handle(SynchronizeGuilds $sync): int
    {
        $result = $sync->synchronize(GameSyncDataset::GuildWars, (bool) $this->option('dry-run'));
        $this->line($result->message);

        return $result->status === GameSyncStatus::Completed ? self::SUCCESS : self::FAILURE;
    }
}
