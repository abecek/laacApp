<?php

declare(strict_types=1);

namespace App\Application\Account\Events;

use App\Models\User;

readonly class PublicUserRegistered
{
    /**
     * Announce that an app user was registered and now awaits email verification.
     */
    public function __construct(
        public User $user,
    ) {}
}
