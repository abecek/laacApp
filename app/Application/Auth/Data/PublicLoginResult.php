<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

use App\Models\User;

final readonly class PublicLoginResult
{
    public function __construct(
        public User $user,
        public bool $requiresTwoFactor,
    ) {}
}
