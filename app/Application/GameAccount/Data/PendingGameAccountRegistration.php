<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Models\GameAccount\GameAccountOperation;

/** Carry only trusted journal state from external provisioning into the LAAC identity transaction. */
final readonly class PendingGameAccountRegistration
{
    public function __construct(
        public GameAccountOperation $operation,
        public string $externalAccountId,
        public string $serverKey,
        public string $driverKey,
        public string $driverProfile,
        public GameAccountProvisioningCredentialState $credentialState,
    ) {}
}
