<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Moderation;

use App\Models\User;

final readonly class ApplySecurityReportHold
{
    public function __construct(private CharacterAccessHolds $holds) {}

    /** Preserve the legacy support flow when automatic holds are disabled. */
    public function apply(User $user, string $reportKey, string $audit): void
    {
        if (config('game-bridge.security_report_hold_enabled') === true) {
            $this->holds->restrictAccount($user, $reportKey, $audit);
        }
    }
}
