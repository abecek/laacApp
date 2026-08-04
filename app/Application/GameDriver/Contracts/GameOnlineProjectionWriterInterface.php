<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameOnlineCharacterData;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;

interface GameOnlineProjectionWriterInterface
{
    public function beginSnapshot(GameSyncContextData $context): void;

    /** @param list<GameOnlineCharacterData> $characters */
    public function writeSnapshotBatch(
        GameSyncContextData $context,
        array $characters,
    ): GameProjectionBatchResultData;

    public function publishSnapshot(GameSyncContextData $context): int;

    public function abortSnapshot(GameSyncContextData $context): void;
}
