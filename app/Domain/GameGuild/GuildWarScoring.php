<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

use InvalidArgumentException;

final class GuildWarScoring
{
    public const string VERSION = 'bilateral-frags-v1';

    /**
     * Bilateral K/D orders sides identically to kill totals, without division or floating-point comparisons.
     *
     * @return string one, two or draw; callers must not label an ongoing war's leader as its winner.
     *
     * @throws InvalidArgumentException If supplied totals are negative.
     */
    public function outcome(int $one, int $two): string
    {
        if ($one < 0 || $two < 0) {
            throw new InvalidArgumentException('War scores cannot be negative.');
        }

        return $one === $two ? 'draw' : ($one > $two ? 'one' : 'two');
    }
}
