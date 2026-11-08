<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Domain\GameCharacter\CharacterDeletionAction;
use Illuminate\Database\Connection;
use Laac\TfsGameDriver\Contracts\TfsCharacterDeletionInterface;
use RuntimeException;

final class FaultableCharacterDeletion implements TfsCharacterDeletionInterface
{
    public ?CharacterDeletionAction $failAfter = null;

    public ?CharacterDeletionAction $failBefore = null;

    public function __construct(private readonly TfsCharacterDeletionInterface $source) {}

    public function fingerprint(Connection $connection, CharacterDeletionTarget $target): string
    {
        return $this->source->fingerprint($connection, $target);
    }

    /** Simulate an unavailable source or lost commit acknowledgement without touching the real game database. */
    public function change(
        Connection $connection,
        CharacterDeletionTarget $target,
        CharacterDeletionAction $action,
    ): void {
        if ($this->failBefore === $action) {
            throw new RuntimeException('Simulated source outage: secret-host/password');
        }
        $this->source->change($connection, $target, $action);
        if ($this->failAfter === $action) {
            $this->failAfter = null;
            throw new RuntimeException('Simulated connection loss after source commit: secret-host/password');
        }
    }
}
