<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

interface GameAccountProvisionerInterface
{
    /**
     * Provision a game account and return the TFS account ID when an implementation exists.
     */
    public function provision(GameAccountProvisioningRequest $request): ?int;
}
