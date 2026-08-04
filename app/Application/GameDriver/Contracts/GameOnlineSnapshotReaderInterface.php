<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSyncCursorData;

interface GameOnlineSnapshotReaderInterface
{
    public function readOnlineSnapshotBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameOnlineBatchData;
}
