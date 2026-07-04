<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

use App\Models\Auth\UserEmailVerificationToken;
use DateTimeInterface;

readonly class CreatedEmailVerificationToken
{
    /**
     * Carry the raw token only in memory so it can be placed into the verification email URL.
     */
    public function __construct(
        public UserEmailVerificationToken $token,
        public string $rawToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
