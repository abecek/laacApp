<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameHouse\SynchronizeHouses;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

final class SynchronizeHousesCommand extends Command
{
    protected $signature = 'game:sync:houses {--dry-run : Validate a full snapshot without writing local data}';

    protected $description = 'Read the profile-owned house database catalog without requiring XML or Lua';

    /** @throws QueryException If even recording a failed synchronization is unavailable. */
    public function handle(SynchronizeHouses $sync): int
    {
        $result = $sync->synchronize((bool) $this->option('dry-run'));
        $this->line($result->message);

        return $result->status === GameSyncStatus::Completed ? self::SUCCESS : self::FAILURE;
    }
}
