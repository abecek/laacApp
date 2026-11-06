<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;

final readonly class GameOnlineSnapshotConsumer
{
    public function __construct(
        private GameDriverConfiguration $configuration,
        private GameSyncBatchValidator $batchValidator,
        private GameOnlineConfiguration $onlineConfiguration,
        private GameOnlineProjectionWriterInterface $projection,
    ) {}

    /** Consume bounded batches; preserve progress counters even if a later source read fails. */
    public function consume(
        GameOnlineSnapshotReaderInterface $reader,
        ?GameSyncContextData $context,
        int &$read,
        int &$created,
        int &$updated,
    ): ?GameSyncCursorData {
        $cursor = null;
        $seenCursors = [];
        $seenCharacters = [];

        do {
            $batch = $reader->readOnlineSnapshotBatch($cursor, $this->configuration->batchSize());
            $this->batchValidator->onlineBatch($batch, $cursor, $this->configuration->batchSize());
            foreach ($batch->characters as $item) {
                $id = $item->character->externalCharacterId;

                if (isset($seenCharacters[$id])) {
                    throw new GameDriverOperationException(
                        GameDriverFailureCategory::DriverApiIncompatible, 'The online source repeated a character.',
                    );
                }

                $seenCharacters[$id] = true;
            }

            if (count($seenCharacters) > $this->onlineConfiguration->maximumCharacters()) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible,
                    'The online snapshot exceeds the configured limit.',
                );
            }

            $read += count($batch->characters);

            if ($context !== null) {
                $projectionResult = $this->projection->writeSnapshotBatch($context, $batch->characters);
                $created += $projectionResult->created;
                $updated += $projectionResult->updated;
            }
            $cursor = $batch->nextCursor;

            if ($cursor !== null && isset($seenCursors[$cursor->value])) {
                throw new GameDriverOperationException(
                    GameDriverFailureCategory::DriverApiIncompatible,
                    'The game driver repeated a synchronization cursor.',
                );
            }

            if ($cursor !== null) {
                $seenCursors[$cursor->value] = true;
            }
        } while (! $batch->complete);

        return $cursor;
    }
}
