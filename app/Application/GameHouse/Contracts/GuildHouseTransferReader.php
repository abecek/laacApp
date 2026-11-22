<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Contracts;

use App\Application\GameHouse\Data\HouseSnapshotData;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

interface GuildHouseTransferReader
{
    /**
     * Read current observations for the exact houses listed in a confirmed source transfer.
     *
     * @throws QueryException If the transfer journal or houses cannot be read.
     * @throws RuntimeException If the observation exceeds the bound or its data is incomplete.
     * @throws Throwable If the source transaction or its lifecycle hooks fail.
     */
    public function readTransferredGuildHouses(string $commandId, int $maximumRows): HouseSnapshotData;
}
