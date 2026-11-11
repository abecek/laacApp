<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

final readonly class GuildMemberPolicy
{
    /** Authorize character roles, not the highest role of another character on the same portal account. */
    public function allows(GuildMemberAction $action, string $actor, string $target, bool $sameCharacter): bool
    {
        if ($action === GuildMemberAction::Leave) {
            return $sameCharacter && $actor === $target && in_array($target, ['member', 'vice_leader'], true);
        }
        if ($sameCharacter || $target === 'leader') {
            return false;
        }

        if ($action === GuildMemberAction::Kick) {
            return in_array($actor.':'.$target, ['leader:member', 'leader:vice_leader', 'vice_leader:member'], true);
        }

        return $actor === 'leader' && $target === ($action === GuildMemberAction::Promote ? 'member' : 'vice_leader');
    }
}
