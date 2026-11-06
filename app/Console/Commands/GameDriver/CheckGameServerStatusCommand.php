<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\GameServerStatus;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class CheckGameServerStatusCommand extends Command
{
    protected $signature = 'game:server:check-status';

    protected $description = 'Check and cache whether the game server responds to TSQP.';

    /** Refresh the status used by the public header without touching online membership. */
    public function handle(GameServerStatus $status): int
    {
        try {
            $responds = $status->refresh();
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        if ($responds === null) {
            $this->warn('Game server status monitoring is disabled. Set GAME_SERVER_STATUS_HOST to enable it.');

            return self::SUCCESS;
        }

        if (! $responds) {
            $this->warn('The game server did not return a valid status response.');

            return self::FAILURE;
        }

        $this->info('The game server responded.');

        return self::SUCCESS;
    }
}
