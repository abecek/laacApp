<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

/** English presentation labels for war agreements, never protocol codes as translation keys. */
final class GuildWarLabels
{
    /** Pending agreement stages describe confirmation from the game, not generic background processing. */
    public function state(?string $state): string
    {
        return match ($state) {
            'proposed' => 'Awaiting acceptance',
            'scheduled' => 'Awaiting start',
            'start_pending' => 'Awaiting game start confirmation',
            'end_pending' => 'Awaiting game end confirmation',
            'active' => 'In progress',
            'ended' => 'Finished',
            'withdrawn' => 'Withdrawn',
            'invalidated' => 'Invalidated',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired',
            default => 'Status unavailable',
        };
    }

    /** Consent policy labels must not modify the protocol value submitted with an agreement. */
    public function mode(?string $mode): string
    {
        return match ($mode) {
            'consensual' => 'Mutual consent',
            'unilateral' => 'Unilateral',
            default => 'Unknown',
        };
    }

    /** A source end cause is mapped before translation, independently from the winning guild or score. */
    public function endReason(?string $reason): string
    {
        return match ($reason) {
            'peace' => 'Peace agreement',
            'surrender' => 'Guild surrendered',
            'guild_deleted' => 'Guild dissolution',
            'administrative' => 'Administrative decision',
            'frag_limit' => 'Frag limit reached',
            'time_limit' => 'War time limit reached',
            default => 'Unknown reason',
        };
    }
}
