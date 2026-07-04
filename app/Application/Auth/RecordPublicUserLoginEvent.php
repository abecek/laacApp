<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\Auth\UserLoginEvent;
use App\Models\User;

class RecordPublicUserLoginEvent
{
    /**
     * Store public login audit records only when the app configuration enables it.
     */
    public function __construct(
        private readonly PublicAuthConfiguration $authConfig,
    ) {}

    /**
     * Record the network context available during a successful public login.
     */
    public function record(User $user, ?string $ipAddress, ?string $userAgent): void
    {
        if (! $this->authConfig->publicLoginHistoryEnabled()) {
            return;
        }

        UserLoginEvent::query()->create([
            'user_id' => $user->getKey(),
            'ip_address' => $ipAddress ?: '0.0.0.0',
            'user_agent' => $userAgent,
            'logged_in_at' => now(),
        ]);
    }
}
