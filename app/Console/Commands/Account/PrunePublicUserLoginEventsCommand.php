<?php

declare(strict_types=1);

namespace App\Console\Commands\Account;

use App\Application\Auth\PrunePublicUserLoginEvents;
use App\Application\Auth\PublicAuthConfiguration;
use Illuminate\Console\Command;

class PrunePublicUserLoginEventsCommand extends Command
{
    protected $signature = 'accounts:prune-public-login-events';

    protected $description = 'Delete one batch of old public user login events.';

    public function handle(
        PrunePublicUserLoginEvents $pruneLoginEvents,
        PublicAuthConfiguration $authConfig,
    ): int {
        if (! $authConfig->publicLoginHistoryCleanupEnabled()) {
            $this->info('Public login event cleanup is disabled.');

            return self::SUCCESS;
        }

        $summary = $pruneLoginEvents->pruneBatch();

        $this->info(sprintf(
            'Public login event cleanup processed %d events, deleted %d older than %s.',
            $summary['processed'],
            $summary['deleted'],
            $summary['cutoff']->format('Y-m-d H:i:s T'),
        ));

        return self::SUCCESS;
    }
}
