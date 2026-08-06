<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountEmailChangeRequest
{
    public function __construct(
        public string $externalAccountId,
        public string $email,
        public string $idempotencyKey,
    ) {}
}
