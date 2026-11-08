<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

use RuntimeException;

/** A known rejection before the game transaction can commit. */
final class GameBanConflictException extends RuntimeException {}
