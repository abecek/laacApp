<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\SynchronizeGameOnlineSnapshot;
use App\Domain\GameDriver\GameDriverFailureCategory;
use Illuminate\Console\Command;

final class SynchronizeGameOnlineCommand extends Command
{
    protected $signature = 'game:sync:online {--dry-run : Validate the snapshot without writing application data}';

    protected $description = 'Publish an online-character snapshot through the active game driver.';

    public function handle(SynchronizeGameOnlineSnapshot $synchronizer): int
    {
        $result = $synchronizer->synchronize((bool) $this->option('dry-run'));
        $this->table(['Property', 'Value'], [
            ['Status', $result->status->value],
            ['Run ID', $result->runId === null ? 'not started' : (string) $result->runId],
            [
                'Failure category',
                $result->failureCategory instanceof GameDriverFailureCategory
                    ? $result->failureCategory->value
                    : 'none',
            ],
            ['Read', (string) $result->read],
            ['Created', (string) $result->created],
            ['Updated', (string) $result->updated],
            ['Missing', (string) $result->missing],
        ]);
        $this->line($result->message);

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }
}
