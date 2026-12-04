<?php

declare(strict_types=1);

namespace App\Application\GameGuild\ViewModels;

final class GuildRecruitmentLabels
{
    /** Admission processing means joining, not a generic background job state. */
    public function state(?string $state): string
    {
        return match ($state) {
            'pending' => 'Pending',
            'officer_review' => 'Officer review',
            'processing' => 'Joining in progress',
            'accepted' => 'Accepted',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired',
            'superseded' => 'No longer applicable',
            default => 'Status unavailable',
        };
    }

    /** Preserve the distinction between an incoming application and an invitation. */
    public function kind(?string $kind): string
    {
        return match ($kind) {
            'application' => 'Application',
            'invitation' => 'Invitation',
            default => 'Unknown',
        };
    }
}
