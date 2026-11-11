<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface TfsGuildLifecycleReaderInterface
{
    /**
     * Return a complete current source observation for a single guild incarnation, never partial candidates.
     *
     * @throws QueryException If source predicates cannot be read.
     * @throws RuntimeException If the membership ceiling is exceeded.
     * @throws PDOException If snapshot transaction setup or commit fails.
     * @throws Throwable If transaction listeners propagate a failure.
     */
    public function read(Connection $connection, string $guildId, int $createdAt,
        int $maximum): ?GuildLifecycleSnapshotData;

    /** @throws QueryException If the acknowledged source join timestamp cannot be read. */
    public function joinTime(Connection $connection, string $commandId, string $payloadHash): ?int;
}
