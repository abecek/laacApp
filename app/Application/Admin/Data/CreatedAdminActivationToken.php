<?php

declare(strict_types=1);

namespace App\Application\Admin\Data;

use App\Models\Auth\AdminUserActivationToken;
use DateTimeInterface;

readonly class CreatedAdminActivationToken
{
    /**
     * Carry the raw token only in memory so it can be placed into the admin activation email URL.
     */
    public function __construct(
        public AdminUserActivationToken $token,
        public string $rawToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
