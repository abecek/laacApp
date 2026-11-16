<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Contracts;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Throwable;

interface GameHouseReaderInterface
{
    /**
     * Return the complete bounded database catalog, without requiring Lua, native extensions or map files.
     *
     * @throws QueryException If the source schema/data cannot be read.
     * @throws RuntimeException If the safety bound is exceeded; never publish a truncated snapshot.
     * @throws PDOException If the source transaction cannot begin, commit or roll back.
     * @throws Throwable If the source transaction lifecycle propagates another failure.
     */
    public function readHouses(int $maximumRows): HouseSnapshotData;
}
