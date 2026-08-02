<?php

declare(strict_types=1);

namespace App\Console\Commands\Account;

use App\Application\Auth\ActivatePendingPublicTwoFactorResets;
use Illuminate\Console\Command;

/** @SuppressWarnings("PHPMD.LongClassName") */
final class ActivatePendingPublicTwoFactorResetsCommand extends Command
{
    protected $signature = 'accounts:activate-pending-two-factor-resets';

    protected $description = 'Activate one batch of due recovery-key-authorized public 2FA resets.';

    public function handle(ActivatePendingPublicTwoFactorResets $activator): int
    {
        $summary = $activator->activateBatch();

        $this->info(sprintf(
            'Public 2FA resets processed %d requests, completed %d, skipped %d, failed %d.',
            $summary['processed'],
            $summary['completed'],
            $summary['skipped'],
            $summary['failed'],
        ));

        return $summary['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
