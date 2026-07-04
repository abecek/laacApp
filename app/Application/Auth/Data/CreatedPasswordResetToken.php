<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

use App\Models\Auth\UserPasswordResetToken;
use DateTimeInterface;

readonly class CreatedPasswordResetToken
{
    public function __construct(
        public UserPasswordResetToken $token,
        public string $rawToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
