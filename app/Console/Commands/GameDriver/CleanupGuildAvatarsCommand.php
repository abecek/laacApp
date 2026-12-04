<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameGuild\Avatars\CleanupGuildAvatars;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use League\Flysystem\FilesystemException;
use PDOException;
use Throwable;

final class CleanupGuildAvatarsCommand extends Command
{
    protected $signature = 'game:guilds:cleanup-images';

    protected $description = 'Remove old detached/staged private guild avatar files';

    /**
     * @throws QueryException If cleanup metadata cannot be read or deleted.
     * @throws FilesystemException If private storage throws instead of returning a retryable failure.
     * @throws PDOException If the cleanup transaction cannot begin, commit or roll back.
     * @throws Throwable If cleanup propagates a transaction listener or storage-extension failure.
     */
    public function handle(CleanupGuildAvatars $cleanup): int
    {
        return $cleanup->run() === 0 ? self::SUCCESS : self::FAILURE;
    }
}
