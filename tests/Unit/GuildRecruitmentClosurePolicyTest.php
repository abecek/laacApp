<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GameGuild\GuildRecruitmentClosurePolicy;
use App\Domain\GameGuild\GuildRecruitmentClosureReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GuildRecruitmentClosurePolicyTest extends TestCase
{
    #[DataProvider('closures')]
    public function test_only_unprocessed_live_grants_are_retired(string $state,
        ?GuildRecruitmentClosureReason $reason, bool $expired, ?string $expected): void
    {
        $this->assertSame($expected, (new GuildRecruitmentClosurePolicy)->state($state, $reason, $expired));
    }

    /** @return list<array{string, GuildRecruitmentClosureReason|null, bool, string|null}> */
    public static function closures(): array
    {
        $joined = GuildRecruitmentClosureReason::JoinedGuild;

        return [['pending', $joined, false, 'superseded'], ['officer_review', $joined, false, 'superseded'],
            ['pending', $joined, true, 'expired'], ['officer_review', $joined, true, 'expired'],
            ['pending', null, false, null], ['pending', null, true, null],
            ['processing', $joined, false, null], ['processing', $joined, true, null],
            ['accepted', $joined, false, null], ['rejected', $joined, false, null],
            ['cancelled', $joined, false, null], ['expired', $joined, false, null],
            ['superseded', $joined, false, null], ['unknown', $joined, false, null]];
    }
}
