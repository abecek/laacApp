<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GameGuild\GuildSuccessionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GuildSuccessionPolicyTest extends TestCase
{
    #[DataProvider('selections')]
    public function test_selection_is_deterministic_and_never_prefers_an_offline_lower_priority_candidate(
        array $candidates, ?string $expected,
    ): void {
        $this->assertSame($expected, (new GuildSuccessionPolicy)->select($candidates));
    }

    /** @return list<array{array, string|null}> */
    public static function selections(): array
    {
        $candidate = static fn (string $id, int $level, ?int $joined, bool $eligible = true): array => [
            'id' => $id, 'level' => $level, 'joined_at' => $joined, 'eligible' => $eligible, 'online' => true,
        ];

        return [[[], null], [[$candidate('9', 10, 100), $candidate('8', 99, 200)], '9'],
            [[$candidate('9', 10, 100), $candidate('8', 99, null)], '8'],
            [[$candidate('9', 10, null), $candidate('8', 99, 100)], '8'],
            [[$candidate('9', 10, 100), $candidate('8', 99, 100)], '8'],
            [[$candidate('9', 99, null), $candidate('8', 99, null)], '8'],
            [[$candidate('9', 99, 100), $candidate('8', 99, 100)], '8'],
            [[$candidate('9', 10, 100), $candidate('8', 99, null, false)], '9'],
            [[$candidate('9', 10, 100, false)], null]];
    }
}
