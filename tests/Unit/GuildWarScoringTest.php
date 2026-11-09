<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GameGuild\GuildWarScoring;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GuildWarScoringTest extends TestCase
{
    #[DataProvider('scores')]
    public function test_bilateral_score_handles_ties_and_zero_deaths_without_division(
        int $one,
        int $two,
        string $outcome,
    ): void {
        $this->assertSame($outcome, (new GuildWarScoring)->outcome($one, $two));
    }

    public function test_negative_totals_are_rejected_instead_of_producing_a_winner(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GuildWarScoring)->outcome(-1, 0);
    }

    /** @return list<array{int, int, string}> */
    public static function scores(): array
    {
        return [[0, 0, 'draw'], [10, 10, 'draw'], [1, 0, 'one'], [0, 1, 'two'], [20, 5, 'one'], [5, 20, 'two']];
    }
}
