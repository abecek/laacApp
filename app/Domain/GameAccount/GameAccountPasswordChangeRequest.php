<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountPasswordChangeRequest
{
    public function __construct(
        public string $externalAccountId,
        public string $plainPassword,
        public string $idempotencyKey,
    ) {}
}
