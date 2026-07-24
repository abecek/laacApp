<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

use App\Models\Auth\UserEmailChangeRequest;
use DateTimeInterface;

final readonly class CreatedEmailChangeRequestData
{
    public function __construct(
        public UserEmailChangeRequest $request,
        public string $confirmationToken,
        public string $securityToken,
        public DateTimeInterface $expiresAt,
    ) {}
}
