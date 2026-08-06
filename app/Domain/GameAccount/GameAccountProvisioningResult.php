<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

final readonly class GameAccountProvisioningResult
{
    public function __construct(public string $externalAccountId) {}
}
