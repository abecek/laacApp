<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

interface GameAccountProvisionerInterface
{
    /**
     * Provision one new engine account without claiming pre-existing rows or retaining credential material.
     */
    public function provision(GameAccountProvisioningRequest $request): GameAccountProvisioningResult;
}
