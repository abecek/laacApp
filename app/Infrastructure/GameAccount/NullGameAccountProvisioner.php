<?php

declare(strict_types=1);

namespace App\Infrastructure\GameAccount;

use App\Domain\GameAccount\GameAccountProvisionerInterface;
use App\Domain\GameAccount\GameAccountProvisioningRequest;

class NullGameAccountProvisioner implements GameAccountProvisionerInterface
{
    /**
     * Keep registration isolated from the TFS database until real provisioning is implemented.
     */
    public function provision(GameAccountProvisioningRequest $request): ?int
    {
        return null;
    }
}
