<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

/** Translate stable public result codes, never raw SQL errors or source exception messages. */
final class GuildAdmissionMessages
{
    public function message(?string $code): ?string
    {
        return $code === null ? null : __(match ($code) {
            'character_online' => 'Log out of the game before accepting guild admission.',
            'ownership_changed' => 'Character ownership changed. Please contact support.',
            'guild_changed' => 'This guild no longer matches the recruitment request.',
            'character_ineligible' => 'The character no longer meets guild admission requirements.',
            'already_member' => 'The character already belongs to a guild.',
            'banned' => 'Guild admission is unavailable while the game account is banned.',
            'premium_required' => 'Premium is required to join this guild.',
            'authority_changed' => 'The approving character no longer has guild permission.',
            'guild_full' => 'This guild has reached its member limit.',
            'expired' => 'The game command expired. You may try again if the request is still pending.',
            default => 'Guild admission was rejected by the game. Please contact support.',
        });
    }
}
