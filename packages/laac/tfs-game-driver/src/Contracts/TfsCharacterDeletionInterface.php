<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Contracts;

use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Domain\GameCharacter\CharacterDeletionAction;
use App\Domain\GameCharacter\CharacterDeletionBlockedException;
use App\Domain\GameCharacter\CharacterDeletionRejectedException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;

interface TfsCharacterDeletionInterface
{
    /**
     * @throws CharacterDeletionRejectedException If source ownership/dependencies prevent scheduling.
     * @throws CharacterDeletionBlockedException If online status or protected dependencies prevent scheduling.
     * @throws QueryException If the source cannot be inspected.
     */
    public function fingerprint(Connection $connection, CharacterDeletionTarget $target): string;

    /**
     * @throws CharacterDeletionRejectedException If current source state does not authorize this transition.
     * @throws CharacterDeletionBlockedException If protected dependencies prevent marking or purging.
     * @throws QueryException If a source statement/commit cannot be confirmed.
     */
    public function change(
        Connection $connection,
        CharacterDeletionTarget $target,
        CharacterDeletionAction $action,
    ): void;
}
