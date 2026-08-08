<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

use InvalidArgumentException;

final readonly class GameAccountCursorData
{
    public const int MAX_LENGTH = 512;

    /**
     * Keep engine-account import cursors opaque and bounded so a driver cannot return unbounded
     * continuation state. This deliberately duplicates the synchronization cursor instead of reusing
     * it: account contracts live in the dependency-free domain layer, and sync cursors are persisted
     * checkpoints resumed across runs, while an import cursor lives inside one command invocation.
     */
    public function __construct(public string $value)
    {
        if ($value === '' || mb_strlen($value) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('A game-account cursor must contain 1 to 512 characters.');
        }
    }
}
