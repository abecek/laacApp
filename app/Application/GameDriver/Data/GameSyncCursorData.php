<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use InvalidArgumentException;

final readonly class GameSyncCursorData
{
    public const int MAX_LENGTH = 512;

    /** Ensure opaque cursors remain bounded and safe for persistence. */
    public function __construct(public string $value)
    {
        if ($value === '' || mb_strlen($value) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('A game synchronization cursor must contain 1 to 512 characters.');
        }
    }
}
