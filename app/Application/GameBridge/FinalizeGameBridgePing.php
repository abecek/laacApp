<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\QueryException;

final readonly class FinalizeGameBridgePing implements GameBridgeResultConsumerInterface
{
    /**
     * Finalize a harmless acknowledgement without refreshing or mutating game projections.
     *
     * @throws GameBridgeException If the consumer acknowledges an unsupported diagnostic outcome.
     * @throws QueryException If the local acknowledgement cannot be finalized.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        if (! (($operation->state === 'applied' && $operation->result_code === 'pong')
            || ($operation->state === 'rejected' && $operation->result_code === 'expired'))) {
            throw new GameBridgeException('Unsupported bridge diagnostic acknowledgement.');
        }
        GameBridgeOperation::query()->whereKey($operation->id)->whereNull('finalized_at')
            ->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
    }
}
