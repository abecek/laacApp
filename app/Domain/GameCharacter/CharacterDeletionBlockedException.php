<?php

declare(strict_types=1);

namespace App\Domain\GameCharacter;

/** Dependency guard rejection; during purge this proves the same existing character/own marker was checked. */
final class CharacterDeletionBlockedException extends CharacterDeletionRejectedException {}
