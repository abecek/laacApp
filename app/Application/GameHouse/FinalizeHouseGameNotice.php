<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameBridge\Contracts\GameBridgeDiscardableConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface as ResultConsumer;
use App\Application\GameHouse\Auctions\RecordHouseSaleNotice;
use App\Application\GameHouse\Rent\NotifyHousePremiumExpiry;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\QueryException;

final class FinalizeHouseGameNotice implements GameBridgeDiscardableConsumerInterface, ResultConsumer
{
    /**
     * Close an expired presentation without claiming the game delivered it.
     *
     * @throws QueryException If the local state cannot be persisted.
     */
    public function discardExpired(GameBridgeOperation $operation): void
    {
        GameBridgeOperation::query()
            ->whereKey($operation->id)
            ->whereNull('finalized_at')
            ->whereNotIn('state', ['applied', 'rejected'])
            ->update([
                'state' => 'rejected',
                'result_code' => 'notice_expired_unconfirmed',
                'finalized_at' => now(),
                'checked_at' => now(),
                'last_error' => null,
            ]);
    }

    /**
     * Close an attempted or obsolete presentation without changing ownership or finance state.
     *
     * @throws GameBridgeException If the acknowledgement does not match the persisted notice.
     * @throws QueryException If the acknowledgement cannot be persisted.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $valid = $operation->state === 'applied' && $operation->result_code === 'attempted';
        $rejected = $operation->state === 'rejected'
            && in_array($operation->result_code, ['expired', 'invalid_payload', 'eligibility_changed'], true);
        $operations = [NotifyHousePremiumExpiry::OPERATION, RecordHouseSaleNotice::PERSONAL_PUBLICATION_OPERATION];
        if (! in_array($operation->operation, $operations, true) || (! $valid && ! $rejected)
            || ! hash_equals($operation->payload_hash, hash('sha256', $operation->payload))) {
            throw new GameBridgeException('Unsupported house notice acknowledgement.');
        }
        GameBridgeOperation::query()->whereKey($operation->id)->whereNull('finalized_at')
            ->update(['finalized_at' => now(), 'checked_at' => now(), 'last_error' => null]);
    }
}
