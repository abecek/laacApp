<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Models\GameBridge\GameBridgeOperation;
use Throwable;

interface GameBridgeResultConsumerInterface
{
    /**
     * Apply the acknowledged outcome locally, idempotently. Never repeat the source mutation here.
     *
     * @throws Throwable If the application transaction or projection refresh fails; reconciliation must retry.
     */
    public function consume(GameBridgeOperation $operation): void;
}
