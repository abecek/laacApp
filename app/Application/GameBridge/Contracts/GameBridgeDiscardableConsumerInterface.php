<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Models\GameBridge\GameBridgeOperation;

interface GameBridgeDiscardableConsumerInterface
{
    /** Close an expired presentation even when no source receipt is available. */
    public function discardExpired(GameBridgeOperation $operation): void;
}
