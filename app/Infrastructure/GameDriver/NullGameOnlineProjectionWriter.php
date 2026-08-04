<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\Data\GameProjectionBatchResultData;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;

final class NullGameOnlineProjectionWriter implements GameOnlineProjectionWriterInterface
{
    public function beginSnapshot(GameSyncContextData $context): void
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::ProjectionFailed,
            'No online projection writer is installed for the configured game driver.',
        );
    }

    public function writeSnapshotBatch(
        GameSyncContextData $context,
        array $characters,
    ): GameProjectionBatchResultData {
        return new GameProjectionBatchResultData(0, 0);
    }

    public function publishSnapshot(GameSyncContextData $context): int
    {
        return 0;
    }

    public function abortSnapshot(GameSyncContextData $context): void {}
}
