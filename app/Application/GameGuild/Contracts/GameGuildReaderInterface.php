<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Contracts;

use App\Application\GameGuild\Data\GameGuildSnapshotData;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface GameGuildReaderInterface
{
    /**
     * Return a complete bounded snapshot; never silently truncate authoritative membership or scores.
     *
     * @throws QueryException If source tables are unavailable.
     * @throws RuntimeException If a dataset exceeds the configured safety bound.
     * @throws PDOException If the source snapshot transaction cannot begin, commit or roll back.
     * @throws Throwable If a profile transaction lifecycle listener propagates another failure.
     */
    public function readGuilds(int $maximumRows): GameGuildSnapshotData;
}
