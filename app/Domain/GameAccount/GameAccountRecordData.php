<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountRecordData
{
    public function __construct(
        public string $externalAccountId,
        public string $nickname,
        public string $email,
        public ?int $premiumEndsAt = null,
    ) {}
}
