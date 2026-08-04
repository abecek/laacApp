<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameSyncCursorData;

interface GameCharacterDeltaReaderInterface
{
    public function readCharacterDeltaBatch(
        ?GameSyncCursorData $cursor,
        int $limit,
    ): GameCharacterBatchData;
}
