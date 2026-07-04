<?php

declare(strict_types=1);

namespace App\Application\Admin;

class AdminActivationConfiguration
{
    private const int MIN_TTL_HOURS = 1;

    private const int MAX_TTL_HOURS = 168;

    /**
     * Return the admin invitation token TTL, clamped to a safe operational range.
     */
    public function tokenTtlHours(): int
    {
        $configuredTtl = (int) config('admin.activation.token_ttl_hours', 24);

        return max(self::MIN_TTL_HOURS, min(self::MAX_TTL_HOURS, $configuredTtl));
    }
}
