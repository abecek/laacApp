<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameBan\SynchronizeGameAccountBans;
use Illuminate\Console\Command;

final class SynchronizeGameAccountBansCommand extends Command
{
    protected $signature = 'game:sync:account-bans {--dry-run : Validate without publication or moderation changes}';

    protected $description = 'Publish account bans and verify uncertain moderation operations independently of online.';

    public function handle(SynchronizeGameAccountBans $synchronizer): int
    {
        $result = $synchronizer->synchronize((bool) $this->option('dry-run'));
        $this->line($result->message);
        $this->line('Active source bans: '.$result->read);

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }
}
