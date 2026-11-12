<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\QueryException;
use Throwable;

interface GameBridgeProgressConsumerInterface
{
    /**
     * Publish durable source progress while runtime effects remain unfinished; never finalize the transport here.
     *
     * @throws QueryException If business progress cannot be persisted.
     * @throws Throwable If a business consumer or transaction extension fails; reconciliation retains the command.
     */
    public function consumeProgress(GameBridgeOperation $operation): void;
}
