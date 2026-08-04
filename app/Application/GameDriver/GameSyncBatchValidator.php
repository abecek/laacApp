<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;

final class GameSyncBatchValidator
{
    public function characterBatch(
        GameCharacterBatchData $batch,
        ?GameSyncCursorData $currentCursor,
        int $limit,
    ): void {
        $this->pagination($batch->nextCursor, $currentCursor, $batch->complete, count($batch->characters), $limit);
        $identifiers = [];

        foreach ($batch->characters as $character) {
            if ($character->externalCharacterId === '') {
                $this->invalidBatch();
            }

            if (isset($identifiers[$character->externalCharacterId])) {
                $this->invalidBatch();
            }

            $identifiers[$character->externalCharacterId] = true;
        }
    }

    public function onlineBatch(
        GameOnlineBatchData $batch,
        ?GameSyncCursorData $currentCursor,
        int $limit,
    ): void {
        $this->pagination($batch->nextCursor, $currentCursor, $batch->complete, count($batch->characters), $limit);
        $identifiers = [];

        foreach ($batch->characters as $onlineCharacter) {
            $identifier = $onlineCharacter->character->externalCharacterId;

            if ($identifier === '' || isset($identifiers[$identifier])) {
                $this->invalidBatch();
            }

            $identifiers[$identifier] = true;
        }
    }

    /** Reject batches that could loop forever, exceed operator bounds, or silently truncate a dataset. */
    private function pagination(
        ?GameSyncCursorData $nextCursor,
        ?GameSyncCursorData $currentCursor,
        bool $complete,
        int $count,
        int $limit,
    ): void {
        if ($count > $limit) {
            $this->invalidBatch();
        }

        if (! $complete && ($nextCursor === null || $nextCursor->value === $currentCursor?->value)) {
            $this->invalidBatch();
        }
    }

    private function invalidBatch(): never
    {
        throw new GameDriverOperationException(
            GameDriverFailureCategory::DriverApiIncompatible,
            'The game driver returned an invalid synchronization batch.',
        );
    }
}
