<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface as ResultConsumer;
use App\Application\GameHouse\SynchronizeHouses;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HousePossessionCase;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Confirms ownership, closes billing and queues verified notices.
 */
final readonly class FinalizeHouseDisposition implements GameBridgeExpiryConsumerInterface, ResultConsumer
{
    public function __construct(
        private SynchronizeHouses $sync,
        private DatabaseManager $database,
        private NotifyFormerHouseOwner $notices,
    ) {}

    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return in_array($operation->operation, [
            QueueHouseDisposition::OPERATION,
            QueueHouseDisposition::GUILD_OPERATION,
            QueueHouseDisposition::GUILD_PREMIUM_OPERATION,
        ], true);
    }

    /**
     * Publish confirmed ownership loss before exposing the house to a new primary auction.
     *
     * @throws GameBridgeException If the receipt or synchronized ownership needs verification.
     * @throws ModelNotFoundException If the case, house or command no longer exists.
     * @throws QueryException If synchronization, case, or recipient data cannot be read or persisted.
     * @throws InvalidArgumentException If the application database connection is invalid.
     * @throws JsonEncodingException If the repossession mail payload cannot be encoded.
     * @throws PDOException If starting, committing or rolling back the transaction fails.
     * @throws Throwable If a model listener fails.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $case = HousePossessionCase::query()->where('bridge_operation_id', $operation->id)->firstOrFail();
        $applied = $operation->state === 'applied' && $operation->result_code === 'repossessed';
        if ($applied) {
            $this->sync->synchronize();
        }
        $this->database->connection('app')->transaction(function () use ($operation, $case, $applied): void {
            $house = GameHouse::query()->lockForUpdate()->findOrFail($case->house_id);
            $current = GameBridgeOperation::query()->lockForUpdate()->findOrFail($operation->id);
            if ($current->finalized_at !== null) {
                return;
            }
            if ($applied) {
                $this->closeOwnership($house, $current);
                if (in_array($case->reason, ['rent', 'guild_rent', AdvanceGuildHousePremium::REASON], true)) {
                    $this->notices->queueRentNotice($house, $current);
                }
            }
            $case->update($this->getResultUpdates($current, $applied, $case->reason));
            $current->update(['finalized_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /**
     * Confirm the projection before closing the open bill and ownership schedule.
     *
     * @throws GameBridgeException If the projected house does not match the disposition.
     * @throws QueryException If the ownership, premium cases, or bill cannot be updated.
     * @throws Throwable If a model listener fails.
     */
    private function closeOwnership(GameHouse $house, GameBridgeOperation $command): void
    {
        if ($house->owner_id !== null || ($command->result_payload['houseId'] ?? null) !== $house->external_id) {
            throw new GameBridgeException('House disposition is awaiting a confirmed source projection.');
        }
        $house->update(['rent_ownership_key' => null, 'next_rent_at' => null]);
        $house->possessionCases()->where('reason', AdvanceGuildHousePremium::REASON)
            ->whereIn('state', ['review', 'informational'])->update(['state' => 'resolved']);
        $house->activeRentBill()->update(['state' => 'closed', 'active_house_id' => null,
            'next_attempt_at' => null]);
    }

    /**
     * Translate verified engine outcomes to the ownership case transition.
     *
     * @return array<string, string|null>
     *
     * @throws GameBridgeException If the outcome requires operator verification.
     */
    private function getResultUpdates(GameBridgeOperation $command, bool $applied, string $reason): array
    {
        $code = $command->result_code;
        if ($applied) {
            return ['state' => 'completed', 'result_code' => $code];
        }
        if ($command->state !== 'rejected' || ! in_array($code,
            ['expired', 'eligibility_restored', 'ownership_changed', 'market_held'], true)) {
            throw new GameBridgeException('House disposition requires operator verification.');
        }
        if ($code === 'expired' || $code === 'market_held') {
            return ['state' => $reason === AdvanceGuildHousePremium::REASON ? 'review' : 'protected',
                'bridge_operation_id' => null, 'result_code' => $code];
        }

        return ['state' => 'resolved', 'result_code' => $code];
    }
}
