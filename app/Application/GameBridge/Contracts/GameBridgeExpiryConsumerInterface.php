<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Models\GameBridge\GameBridgeOperation;

interface GameBridgeExpiryConsumerInterface
{
    /**
     * Opt in only when the source atomically recovers prior execution or rejects an unexecuted expired envelope.
     * Delivery must preserve the original ID, payload, hash and expiry; it must never renew authority to mutate.
     */
    public function canDeliverExpired(GameBridgeOperation $operation): bool;
}
