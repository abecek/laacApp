<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\SynchronizeGameDeathSnapshot;
use Illuminate\Console\Command;

final class SynchronizeGameDeathsCommand extends Command
{
    protected $signature = 'game:sync:deaths {--dry-run : Validate the snapshot without writing application data}';

    protected $description = 'Publish global and per-character death history through the active game driver.';

    /** Print only bounded operational data and the sanitized result. */
    public function handle(SynchronizeGameDeathSnapshot $synchronizer): int
    {
        $result = $synchronizer->synchronize((bool) $this->option('dry-run'));
        $this->table(['Property', 'Value'], [
            ['Status', $result->status->value],
            ['Run ID', $result->runId === null ? 'not started' : (string) $result->runId],
            ['Failure category', $result->failureCategory->value ?? 'none'],
            ['Read', (string) $result->read],
        ]);
        $this->line($result->message);

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }
}
