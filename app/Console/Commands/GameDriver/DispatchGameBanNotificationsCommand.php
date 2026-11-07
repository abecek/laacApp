<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Jobs\GameBan\SendGameBanNotification;
use App\Models\GameBan\GameBanNotification;
use Illuminate\Console\Command;
use Throwable;

final class DispatchGameBanNotificationsCommand extends Command
{
    protected $signature = 'game:bans:dispatch-notifications';

    protected $description = 'Queue pending durable ban emails without touching the game database';

    /**
     * Dispatch outside ban transactions; queue outages leave every intent available for a later scheduler tick.
     *
     * @throws Throwable If the app database or queue backend is unavailable.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function handle(): int
    {
        foreach (GameBanNotification::query()->whereNull('sent_at')->whereNull('discarded_at')
            ->orderBy('id')->limit(100)->get() as $event) {
            SendGameBanNotification::dispatch($event->id);
        }

        return self::SUCCESS;
    }
}
