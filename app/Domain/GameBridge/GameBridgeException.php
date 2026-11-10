<?php

declare(strict_types=1);

namespace App\Domain\GameBridge;

use RuntimeException;

/** A safe, user-displayable availability or reconciliation failure; previous exceptions retain technical detail. */
final class GameBridgeException extends RuntimeException {}
