<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\War\ProcessGuildWars;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

final class ProcessGuildWarsCommand extends Command
{
    protected $signature = 'game:guilds:process-wars';

    protected $description = 'Expire local war proposals and dispatch capability-gated war commands';

    /**
     * @throws QueryException If local agreement state cannot be scanned.
     * @throws Throwable If reporting a recovery failure fails.
     */
    public function handle(ProcessGuildWars $processor): int
    {
        $processor->run();

        return self::SUCCESS;
    }
}
