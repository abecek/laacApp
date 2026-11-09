<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameGuild\Data\GameGuildSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface TfsGuildReaderInterface
{
    /**
     * Read a profile-mapped consistent snapshot, independently of portal feature visibility.
     *
     * @throws QueryException If source schema or reads fail.
     * @throws RuntimeException If the complete source dataset exceeds the safety bound.
     * @throws PDOException If the source snapshot transaction cannot begin, commit or roll back.
     * @throws Throwable If a profile transaction lifecycle listener propagates another failure.
     */
    public function read(Connection $connection, string $dataset, int $limit): GameGuildSnapshotData;
}
