<?php

declare(strict_types=1);

namespace App\Console\Commands\Support;

use App\Application\Support\AutoCloseResolvedSupportTickets;
use App\Application\Support\SupportOperationsLogger;
use Illuminate\Console\Command;
use Throwable;

class AutoCloseResolvedSupportTicketsCommand extends Command
{
    protected $signature = 'support:tickets:auto-close-resolved';

    protected $description = 'Move one batch of old resolved support tickets to closed.';

    public function handle(
        AutoCloseResolvedSupportTickets $autoCloser,
        SupportOperationsLogger $logger,
    ): int {
        try {
            $summary = $autoCloser->closeBatch();
        } catch (Throwable $exception) {
            $logger->autoCloseResolvedCommandFailed($exception);
            $this->error('Auto-close failed. Check support operations logs for details.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Auto-close processed %d support tickets, skipped %d.',
            $summary['processed'],
            $summary['skipped'],
        ));

        return self::SUCCESS;
    }
}
