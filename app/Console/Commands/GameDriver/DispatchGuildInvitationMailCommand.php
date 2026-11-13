<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Jobs\GameGuild\SendGuildInvitationMail;
use App\Models\GameGuild\GuildInvitationMail;
use Illuminate\Console\Command;
use Throwable;

final class DispatchGuildInvitationMailCommand extends Command
{
    protected $signature = 'game:guilds:dispatch-invitation-mail';

    protected $description = 'Queue pending guild invitation emails without writing to the game database';

    /**
     * Dispatch outside recruitment transactions; queue outages leave durable events for the next pass.
     *
     * @throws Throwable If the app database or queue is unavailable.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function handle(): int
    {
        foreach (GuildInvitationMail::query()->whereNull('sent_at')->whereNull('discarded_at')
            ->orderBy('id')->limit(100)->get() as $mail) {
            SendGuildInvitationMail::dispatch($mail->id);
        }

        return self::SUCCESS;
    }
}
