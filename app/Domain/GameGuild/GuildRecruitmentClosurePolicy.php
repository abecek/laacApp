<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

final readonly class GuildRecruitmentClosurePolicy
{
    /** Only unprocessed live grants can be retired by an observation; expiry retains its more precise status. */
    public function state(string $state, ?GuildRecruitmentClosureReason $reason, bool $expired): ?string
    {
        if (! in_array($state, ['pending', 'officer_review'], true) || $reason === null) {
            return null;
        }

        return $expired ? 'expired' : 'superseded';
    }
}
