<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;

final class GameSyncBatchValidator
{
    public function __construct(private readonly GameCharacterSkillValidator $skills) {}

    public function characterBatch(
        GameCharacterBatchData $batch,
        ?GameSyncCursorData $currentCursor,
        int $limit,
    ): void {
        $this->pagination($batch->nextCursor, $currentCursor, $batch->complete, count($batch->characters), $limit);
        $identifiers = [];

        foreach ($batch->characters as $character) {
            if (! $this->validCharacter($character)) {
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

            if (! $this->validCharacter($onlineCharacter->character) || isset($identifiers[$identifier])) {
                $this->invalidBatch();
            }

            $identifiers[$identifier] = true;
        }
    }

    /** Reject malformed canonical fields before they reach the application database. */
    private function validCharacter(GameCharacterData $character): bool
    {
        return $this->validIdentity($character)
            && $this->boundedText($character->vocationKey, 64)
            && $this->validVocationName($character->vocationName)
            && $this->validVocationGroup($character)
            && $this->skills->valid($character->skills)
            && $this->boundedText($character->sexKey, 64);
    }

    private function validIdentity(GameCharacterData $character): bool
    {
        return $this->boundedText($character->externalCharacterId, 128)
            && $this->boundedText($character->externalAccountId, 128)
            && $this->boundedText($character->name, 255)
            && trim($character->name) !== '' && $this->validProgress($character);
    }

    private function validProgress(GameCharacterData $character): bool
    {
        return $character->level >= 0
            && $character->level <= 4_294_967_295
            && preg_match('/^(0|[1-9][0-9]{0,38})$/', $character->experience) === 1;
    }

    private function validVocationName(?string $name): bool
    {
        return $name === null || $this->boundedText($name, 255);
    }

    /** Require group key and label together while retaining compatibility with drivers that expose neither. */
    private function validVocationGroup(GameCharacterData $character): bool
    {
        if ($character->vocationGroupKey === null || $character->vocationGroupName === null) {
            return $character->vocationGroupKey === null && $character->vocationGroupName === null;
        }

        return $this->boundedText($character->vocationGroupKey, 64)
            && $this->boundedText($character->vocationGroupName, 255);
    }

    private function boundedText(string $value, int $maximum): bool
    {
        return $value !== ''
            && mb_strlen($value) <= $maximum
            && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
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
