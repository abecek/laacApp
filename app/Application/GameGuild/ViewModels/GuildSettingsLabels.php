<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

final class GuildSettingsLabels
{
    /** Recruitment availability is independent of a member's rank. */
    public function recruitmentMode(?string $mode): string
    {
        return match ($mode) {
            'open' => 'Open',
            'invitation_only' => 'Invitation only',
            'closed' => 'Closed',
            default => 'Unknown',
        };
    }

    /** Invitation permissions describe a set of people, not a rank assigned to one character. */
    public function invitationRole(?string $role): string
    {
        return match ($role) {
            'leader' => 'Leader',
            'vice_leader' => 'Leader and Vice-Leaders',
            'member' => 'All members',
            default => 'Unknown',
        };
    }
}
