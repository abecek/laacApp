<?php

declare(strict_types=1);

namespace App\Domain\GameCharacter;

use RuntimeException;

/** A known rejection before a source commit, unlike an ambiguous database/connection failure. */
final class CharacterCreationRejected extends RuntimeException {}
