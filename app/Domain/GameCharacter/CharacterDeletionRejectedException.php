<?php

declare(strict_types=1);

namespace App\Domain\GameCharacter;

use RuntimeException;

/** A known source rejection before any write, not an unknown SQL/commit outcome. */
class CharacterDeletionRejectedException extends RuntimeException {}
