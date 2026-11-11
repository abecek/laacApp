<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\GameGuild\GuildMemberAction;
use App\Domain\GameGuild\GuildMemberPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GuildMemberPolicyTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_character_roles_never_inherit_an_accounts_other_character_permissions(
        string $action, string $actor, string $target, bool $same, bool $allowed,
    ): void {
        $this->assertSame($allowed, (new GuildMemberPolicy)->allows(
            GuildMemberAction::from($action), $actor, $target, $same,
        ));
    }

    /** @return list<array{string, string, string, bool, bool}> */
    public static function cases(): array
    {
        return [
            ['leave', 'member', 'member', true, true], ['leave', 'vice_leader', 'vice_leader', true, true],
            ['leave', 'leader', 'leader', true, false], ['leave', 'member', 'member', false, false],
            ['kick', 'leader', 'member', false, true], ['kick', 'leader', 'vice_leader', false, true],
            ['kick', 'vice_leader', 'member', false, true], ['kick', 'vice_leader', 'vice_leader', false, false],
            ['kick', 'member', 'member', false, false], ['kick', 'leader', 'leader', false, false],
            ['kick', 'member', 'member', true, false], ['kick', 'outsider', 'member', false, false],
            ['promote', 'leader', 'member', false, true], ['promote', 'vice_leader', 'member', false, false],
            ['promote', 'member', 'member', false, false], ['promote', 'leader', 'leader', false, false],
            ['promote', 'leader', 'vice_leader', false, false], ['demote', 'leader', 'vice_leader', false, true],
            ['demote', 'vice_leader', 'vice_leader', true, false], ['demote', 'leader', 'member', false, false],
        ];
    }
}
