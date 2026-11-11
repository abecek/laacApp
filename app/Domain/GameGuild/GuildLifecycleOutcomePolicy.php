<?php

declare(strict_types=1);

namespace App\Domain\GameGuild;

final readonly class GuildLifecycleOutcomePolicy
{
    /** Only a conclusive source rejection permits a new automatic attempt; timeouts are not rejection. */
    public function retry(string $action, string $mode, string $state, ?string $code): bool
    {
        return $state === 'rejected' && ($mode === 'system' || $action === 'dissolve')
            && in_array($code, ['character_online', 'guild_online', 'active_war', 'expired',
                'candidate_changed'], true);
    }
}
