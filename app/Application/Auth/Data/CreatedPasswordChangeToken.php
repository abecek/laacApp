<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

use App\Models\Auth\UserPasswordChangeToken;
use DateTimeInterface;

readonly class CreatedPasswordChangeToken
{
    public function __construct(
        public UserPasswordChangeToken $token,
        public string $rawToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
