<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

readonly class GameAccountProvisioningRequest
{
    /**
     * Describe future TFS account creation input without exposing game database details.
     */
    public function __construct(
        public string $nickname,
        public string $email,
        public string $plainPassword,
        public string $idempotencyKey,
        public GameAccountProvisioningCredentialState $credentialState = GameAccountProvisioningCredentialState::Active,
    ) {}
}
