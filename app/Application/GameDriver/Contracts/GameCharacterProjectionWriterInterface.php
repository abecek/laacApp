<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;

interface GameCharacterProjectionWriterInterface
{
    public function begin(GameSyncContextData $context): void;

    /** @param list<GameCharacterData> $characters */
    public function writeBatch(
        GameSyncContextData $context,
        array $characters,
    ): GameProjectionBatchResultData;

    public function complete(GameSyncContextData $context): int;

    public function abort(GameSyncContextData $context): void;
}
