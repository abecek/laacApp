<?php

declare(strict_types=1);

namespace App\Domain\GameCharacter;

/** The source account is at capacity; pending deletions continue to occupy character slots. */
final class CharacterLimitReachedException extends CharacterCreationRejectedException
{
    public function __construct(public readonly int $maximum)
    {
        parent::__construct('The game account character limit has been reached.');
    }
}
