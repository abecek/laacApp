<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Synchronization;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\QueryException;

final readonly class FinalizeGuildRuntimeRefresh implements GameBridgeResultConsumerInterface
{
    /**
     * Finalize diagnostic evidence only; this PoC does not publish guild projections or perform business SQL.
     *
     * @throws GameBridgeException If an unsupported result is presented as a refresh acknowledgement.
     * @throws QueryException If the local acknowledgement cannot be finalized.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $rejections = ['expired', 'invalid_payload', 'guild_changed', 'invalid_guild_id',
            'database_unavailable', 'invalid_guild_state', 'source_identity_changed', 'clones_unsupported'];
        if ($operation->operation !== 'guild.refresh.v1'
            || ! (($operation->state === 'applied' && $operation->result_code === 'refreshed')
                || ($operation->state === 'rejected' && in_array($operation->result_code, $rejections, true)))) {
            throw new GameBridgeException('Unsupported guild refresh acknowledgement.');
        }
        GameBridgeOperation::query()->whereKey($operation->id)->whereNull('finalized_at')
            ->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
    }
}
