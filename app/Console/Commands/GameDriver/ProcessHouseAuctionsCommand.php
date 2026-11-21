<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameHouse\Auctions\AdvanceHouseAuctions;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Throwable;

final class ProcessHouseAuctionsCommand extends Command
{
    protected $signature = 'game:houses:process-auctions';

    protected $description = 'Reconcile house funds, close due auctions and confirm runtime purchases.';

    /**
     * @throws QueryException|ModelNotFoundException If maintenance queues or reconciliation diagnostics fail.
     * @throws Throwable If reconciliation model listeners or reporting a failure itself fail.
     */
    public function handle(AdvanceHouseAuctions $auctions): int
    {
        $auctions->run();
        $this->info('House auction reconciliation completed; pending source confirmations remain queued.');

        return self::SUCCESS;
    }
}
