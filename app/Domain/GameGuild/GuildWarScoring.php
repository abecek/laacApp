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

    /**
     * Ratio is informational only; zero deaths are undefined, not infinity or a fabricated zero ratio.
     *
     * @return array<string, array{kills: int, deaths: int, ratio: string}>
     *
     * @throws InvalidArgumentException If either total is negative.
     */
    public function statistics(int $one, int $two): array
    {
        $this->outcome($one, $two);

        return [
            'one' => ['kills' => $one, 'deaths' => $two,
                'ratio' => $two === 0 ? '—' : number_format($one / $two, 2, '.', '')],
            'two' => ['kills' => $two, 'deaths' => $one,
                'ratio' => $one === 0 ? '—' : number_format($two / $one, 2, '.', '')],
        ];
    }
}
