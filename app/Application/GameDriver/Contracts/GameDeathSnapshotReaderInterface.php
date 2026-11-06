<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterDeathData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;

interface GameDeathSnapshotReaderInterface
{
    /**
     * Yield the union of both windows from one source snapshot, newest first.
     * Preserve distinct source rows even when their public fields are identical.
     *
     * @return iterable<GameCharacterDeathData>
     *
     * @throws GameDriverOperationException When the source cannot provide a valid snapshot.
     */
    public function readDeathSnapshot(int $globalLimit, int $perCharacterLimit, int $maximumRows): iterable;
}
