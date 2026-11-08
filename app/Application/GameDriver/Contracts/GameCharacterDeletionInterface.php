<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Domain\GameCharacter\CharacterDeletionBlockedException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use RuntimeException;

interface GameCharacterDeletionInterface
{
    /**
     * Inspect an eligible offline source character before recording a durable intent; no source writes.
     *
     * @throws CharacterDeletionRejectedException If ownership or source dependencies prevent deletion.
     * @throws RuntimeException If the authoritative source cannot be read.
     */
    public function deletionFingerprint(CharacterDeletionTarget $target): string;

    /**
     * Compare-and-set our marker or purge exactly that source incarnation; retries must inspect before writing.
     *
     * @throws CharacterDeletionRejectedException If identity, marker, online state or dependencies prevent the action.
     * @throws CharacterDeletionBlockedException If dependencies block marking, or block purging after confirming
     *                                           the same existing source row and owned marker.
     * @throws RuntimeException If a statement/commit cannot be confirmed; the durable intent must remain retryable.
     */
    public function changeCharacterDeletion(CharacterDeletionTarget $target, CharacterDeletionAction $action): void;
}
