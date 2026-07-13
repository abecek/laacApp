<?php

declare(strict_types=1);

namespace App\Console\Commands\Account;

use App\Application\Account\AccountActivityLogger;
use App\Application\Account\ActivatePendingPublicUserRecoveryKeyChanges;
use Illuminate\Console\Command;
use Throwable;

class ActivatePendingRecoveryKeyChangesCommand extends Command
{
    protected $signature = 'accounts:activate-pending-recovery-keys';

    protected $description = 'Activate one batch of delayed public recovery key changes.';

    public function handle(
        ActivatePendingPublicUserRecoveryKeyChanges $activator,
        AccountActivityLogger $logger,
    ): int {
        try {
            $summary = $activator->activateBatch();
        } catch (Throwable $exception) {
            $logger->recoveryKeyChangeActivationFailed(0, $exception);
            $this->error('Recovery key activation failed. Check account logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Recovery key activation processed %d requests, activated %d, skipped %d, failed %d.',
            $summary['processed'],
            $summary['activated'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
