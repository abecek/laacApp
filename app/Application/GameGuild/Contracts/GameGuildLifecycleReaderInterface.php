<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Contracts;

use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

interface GameGuildLifecycleReaderInterface
{
    /**
     * Read the current source incarnation and complete bounded membership; null means identity is absent.
     *
     * @throws QueryException If source state cannot be read.
     * @throws RuntimeException If the complete source membership exceeds the configured bound.
     * @throws InvalidArgumentException If source configuration is invalid.
     * @throws Throwable If a snapshot transaction lifecycle extension fails.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     */
    public function readGuildLifecycle(string $guildId, int $createdAt, int $maximum): ?GuildLifecycleSnapshotData;

    /**
     * Return the engine's actual acknowledged join time, never the portal request/import timestamp.
     *
     * @throws QueryException If the acknowledged source command cannot be read.
     * @throws InvalidArgumentException If source configuration is invalid.
     */
    public function readGuildJoinTime(string $commandId, string $payloadHash): ?int;
}
