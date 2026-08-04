<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;

final class NullGameCharacterProjectionWriter implements GameCharacterProjectionWriterInterface
{
    public function begin(GameSyncContextData $context): void
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::ProjectionFailed,
            'No character projection writer is installed for the configured game driver.',
        );
    }

    public function writeBatch(GameSyncContextData $context, array $characters): GameProjectionBatchResultData
    {
        return new GameProjectionBatchResultData(0, 0);
    }

    public function complete(GameSyncContextData $context): int
    {
        return 0;
    }

    public function abort(GameSyncContextData $context): void {}
}
