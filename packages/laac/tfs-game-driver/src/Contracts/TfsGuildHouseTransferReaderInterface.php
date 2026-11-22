<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface TfsGuildHouseTransferReaderInterface
{
    /**
     * Read only house identities selected by the source leadership transfer journal.
     *
     * @throws QueryException If the transfer journal or houses cannot be read.
     * @throws RuntimeException If the bounded observation is incomplete.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If source transaction lifecycle listeners propagate another failure.
     */
    public function readTransferred(Connection $connection, string $commandId, int $maximum): HouseSnapshotData;
}
