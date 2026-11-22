<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Jobs\GameHouse\SendGuildHouseSaleApprovalMail;
use App\Jobs\GameHouse\SendHouseOutbidMail;
use App\Jobs\GameHouse\SendHouseSaleMail;
use App\Models\GameHouse\GuildHouseSaleApprovalMail;
use App\Models\GameHouse\HouseOutbidMail;
use App\Models\GameHouse\HouseSaleMail;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

final class DispatchHouseOutbidMailCommand extends Command
{
    protected $signature = 'game:houses:dispatch-outbid-mail';

    protected $description = 'Queue pending house auction emails';

    /**
     * Durable intents survive queue outages and are redispatched on the next scheduler pass.
     *
     * @throws QueryException If pending mail intents cannot be read from the app database.
     * @throws Throwable If queue dispatch or model/queue lifecycle extensions fail.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function handle(): int
    {
        $pendingMail = HouseOutbidMail::query()
            ->whereNull('sent_at')
            ->whereNull('discarded_at')
            ->orderBy('id')
            ->limit(100)
            ->get();
        foreach ($pendingMail as $mail) {
            SendHouseOutbidMail::dispatch($mail->id);
        }
        $sales = HouseSaleMail::query()
            ->whereNull('sent_at')
            ->whereNull('discarded_at')
            ->orderBy('id')
            ->limit(100)
            ->get();
        foreach ($sales as $mail) {
            SendHouseSaleMail::dispatch($mail->id);
        }
        $approvals = GuildHouseSaleApprovalMail::query()
            ->whereNull('sent_at')
            ->whereNull('discarded_at')
            ->orderBy('id')
            ->limit(100)
            ->get();
        foreach ($approvals as $mail) {
            SendGuildHouseSaleApprovalMail::dispatch($mail->id);
        }

        return self::SUCCESS;
    }
}
