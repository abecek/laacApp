<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

use RuntimeException;

/** A read failed or a source transaction result cannot be confirmed; never implies a rolled-back write. */
final class GameBanSourceFailureException extends RuntimeException {}
