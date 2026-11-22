<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Contracts;

use Illuminate\Database\QueryException;

interface HouseOwnershipHistoryReader
{
    /**
     * @return list<array{revision: string, previous: string|null, owner: string|null, at: int, representative: bool}>
     *
     * @throws QueryException If the source journal cannot be read.
     */
    public function readHouseOwnershipHistory(string $houseId): array;
}
