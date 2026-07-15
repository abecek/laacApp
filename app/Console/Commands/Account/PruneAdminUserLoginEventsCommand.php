<?php

declare(strict_types=1);

namespace App\Console\Commands\Account;

use App\Application\Auth\AdminAuthConfiguration;
use App\Application\Auth\PruneAdminUserLoginEvents;
use Illuminate\Console\Command;

class PruneAdminUserLoginEventsCommand extends Command
{
    protected $signature = 'accounts:prune-admin-login-events';

    protected $description = 'Delete one batch of old admin login activity events.';

    public function handle(
        PruneAdminUserLoginEvents $pruneLoginEvents,
        AdminAuthConfiguration $authConfig,
    ): int {
        if (! $authConfig->loginHistoryCleanupEnabled()) {
            $this->info('Admin login event cleanup is disabled.');

            return self::SUCCESS;
        }

        $summary = $pruneLoginEvents->pruneBatch();

        $this->info(sprintf(
            'Admin login event cleanup processed %d events, deleted %d older than %s.',
            $summary['processed'],
            $summary['deleted'],
            $summary['cutoff']->format('Y-m-d H:i:s T'),
        ));

        return self::SUCCESS;
    }
}
