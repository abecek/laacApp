<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\Recruitment\ExpireGuildRecruitment;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

final class ExpireGuildRecruitmentCommand extends Command
{
    protected $signature = 'game:guilds:expire-requests';

    protected $description = 'Expire pending portal guild grants and retire requests invalidated by local observations';

    /**
     * Expire bounded batches and reconcile recruitment invalidated by published source observations.
     *
     * @throws QueryException If maintenance persistence fails.
     * @throws JsonEncodingException If an audit payload cannot be encoded.
     * @throws PDOException If transaction setup or commit fails.
     * @throws Throwable If transaction lifecycle listeners fail.
     */
    public function handle(ExpireGuildRecruitment $expiry): int
    {
        $this->components->info('Expired recruitment requests: '.$expiry->run());

        return self::SUCCESS;
    }
}
