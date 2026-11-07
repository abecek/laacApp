<?php

declare(strict_types=1);

namespace App\Domain\GameAccount\Contracts;

use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameAccount\GameAccountProvisioningResult;

interface GameAccountProvisionerInterface
{
    /**
     * Provision one new engine account without claiming pre-existing rows or retaining credential material.
     */
    public function provision(GameAccountProvisioningRequest $request): GameAccountProvisioningResult;
}
