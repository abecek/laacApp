<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

final readonly class GuildLifecycleMessages
{
    /** Present stable source outcomes only, never raw engine errors or command payloads. */
    public function result(?string $code): ?string
    {
        return $code === null ? null : __(match ($code) {
            'leadership_transferred' => 'Guild leadership transferred.',
            'guild_dissolved', 'guild_missing' => 'The guild has been dissolved.',
            'character_online' => 'Both the previous and new leader must be logged out.',
            'guild_online' => 'All guild members must be logged out before dissolution can complete.',
            'active_war' => 'An active guild war prevents dissolution.',
            'guild_house_owned' => 'Sell the guild house before dissolving the guild.',
            'guild_house_runtime_required' => 'Guild leadership transfer requires the house runtime extension.',
            'guild_house_ownership_changed' => 'Guild house ownership changed and requires administrator review.',
            'candidate_changed' => 'Successor eligibility changed. Automatic selection will be checked again.',
            'ban_changed' => 'The indefinite leader ban changed; succession was not applied.',
            default => 'Guild state changed or the operation was rejected. Refresh or contact support.',
        });
    }
}
