<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface TfsHouseReaderInterface
{
    /**
     * Read profile-owned columns and interpret owner identity without assuming a universal engine schema.
     *
     * @throws QueryException If the native house catalog cannot be read.
     * @throws RuntimeException If the full snapshot exceeds its safety bound.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If source transaction lifecycle listeners propagate another failure.
     */
    public function read(Connection $connection, int $maximum): HouseSnapshotData;
}
