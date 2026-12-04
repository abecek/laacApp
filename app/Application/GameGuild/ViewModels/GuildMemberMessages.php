<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

use App\Domain\GameGuild\GuildMemberAction;

final class GuildMemberMessages
{
    public function label(GuildMemberAction $action): string
    {
        return __(match ($action) {
            GuildMemberAction::Leave => 'Leave guild', GuildMemberAction::Kick => 'Kick member',
            GuildMemberAction::Promote => 'Promote to vice-leader', GuildMemberAction::Demote => 'Demote to member',
        });
    }

    /** Present stable source codes only; no SQL errors, payloads or connection diagnostics enter public output. */
    public function result(?string $code): ?string
    {
        return $code === null ? null : __(match ($code) {
            'member_removed' => 'Guild membership removed.', 'rank_changed' => 'Guild rank changed.',
            'character_online' => 'The target character must be logged out. Log out and submit a new request.',
            'active_war' => 'Members cannot leave or be removed during an active guild war.',
            'leader_protected' => 'The guild leader cannot leave or be removed before transferring leadership.',
            'membership_changed' => 'Guild membership or rank changed. Refresh the guild data before trying again.',
            'guild_changed' => 'The guild identity or leadership changed. Refresh before trying again.',
            'authority_changed' => 'The selected character no longer has permission for this action.',
            'ownership_changed' => 'Character ownership changed. Please contact support.',
            'character_ineligible' => 'The character is protected or pending deletion.',
            'banned' => 'Guild management is unavailable while your game account is banned.',
            'expired' => 'The game command expired. Submit a new request if the action is still needed.',
            default => 'The game rejected the member change. Please contact support.',
        });
    }
}
