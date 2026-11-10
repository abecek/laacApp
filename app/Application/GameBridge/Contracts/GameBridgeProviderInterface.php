<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Domain\GameBridge\GameBridgeException;

interface GameBridgeProviderInterface
{
    /** @throws GameBridgeException If this profile cannot initialize its runtime command transport. */
    public function bridgeTransport(): GameBridgeTransportInterface;
}
