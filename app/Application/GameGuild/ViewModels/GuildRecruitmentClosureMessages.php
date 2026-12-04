<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

use App\Models\GameGuild\GuildRecruitmentRequest;

final readonly class GuildRecruitmentClosureMessages
{
    /** Translate only known reason codes; captured names remain plain text for the caller to escape. */
    public function forRequest(GuildRecruitmentRequest $request): ?string
    {
        if ($request->state !== 'superseded') {
            return null;
        }

        return match ($request->superseded_reason) {
            'joined_guild' => $request->superseded_guild_name === null
                ? __('The character has joined a guild.')
                : __('The character has joined :guild.', ['guild' => $request->superseded_guild_name]),
            'already_member' => __('The game confirmed that this character already belonged to a guild.'),
            'ownership_changed' => __('The character changed accounts. A new invitation or application is required.'),
            'character_deletion' => __('The character is scheduled for deletion or has been deleted.'),
            'guild_unavailable' => __('This guild is no longer available.'),
            default => __('This invitation or application is no longer applicable.'),
        };
    }
}
