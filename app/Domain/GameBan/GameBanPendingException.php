<?php

declare(strict_types=1);

namespace App\Domain\GameBan;

use RuntimeException;

/** The engine may have committed; only source verification may finish this operation. */
final class GameBanPendingException extends RuntimeException {}
