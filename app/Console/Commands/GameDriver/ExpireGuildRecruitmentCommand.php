<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\ExpireGuildRecruitment;
use Illuminate\Console\Command;

final class ExpireGuildRecruitmentCommand extends Command
{
    protected $signature = 'game:guilds:expire-requests';

    protected $description = 'Expire a bounded batch of pending portal guild applications and invitations';

    public function handle(ExpireGuildRecruitment $expiry): int
    {
        $this->components->info('Expired recruitment requests: '.$expiry->run());

        return self::SUCCESS;
    }
}
