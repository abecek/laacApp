<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Contracts;

use App\Application\GameGuild\Data\GameGuildSnapshotData;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface GameGuildWarReaderInterface
{
    /**
     * Return wars and their source-identified kills without resolving historical names to present characters.
     *
     * @throws QueryException If source tables are unavailable.
     * @throws RuntimeException If complete source history exceeds the configured bound.
     * @throws PDOException If the source snapshot transaction cannot begin, commit or roll back.
     * @throws Throwable If a profile transaction lifecycle listener propagates another failure.
     */
    public function readGuildWars(int $maximumRows): GameGuildSnapshotData;
}
