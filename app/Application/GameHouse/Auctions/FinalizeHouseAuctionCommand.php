<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\Contracts\GameBridgeExpiryConsumerInterface;
use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameHouse\SynchronizeHouses;
use App\Domain\GameDriver\GameSyncStatus;
use App\Domain\GameHouse\HouseAuctionException;
use App\Domain\GameHouse\HouseBidPolicy;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Propagated exception imports add no runtime dependencies.
 */
final readonly class FinalizeHouseAuctionCommand implements
    GameBridgeExpiryConsumerInterface,
    GameBridgeResultConsumerInterface
{
    public function __construct(
        private DatabaseManager $database,
        private HouseBidPolicy $bids,
        private RecordHouseOutbidMail $outbidMail,
        private SynchronizeHouses $synchronize,
        private FinalizeHouseSaleEffects $sales,
        private AssertHouseAuctionReceipt $evidence,
    ) {}

    /** Source handlers consult durable native receipts before refusing any unexecuted expired envelope. */
    public function canDeliverExpired(GameBridgeOperation $operation): bool
    {
        return in_array($operation->operation, ['house.reserve.v1', 'house.release.v1', 'house.purchase.v1',
            'house.sale.reserve.v1', 'house.sale.settle.v1'], true);
    }

    /**
     * Consume only terminal, identity-matched native receipts. Never move source funds in an acknowledgement.
     *
     * @throws HouseAuctionException If an apparent success lacks the expected exact financial evidence.
     * @throws JsonException If immutable purchase evidence is malformed.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws QueryException|ModelNotFoundException If a recorded financial intent cannot be read or updated.
     * @throws PDOException If confirmation cannot begin, commit or roll back its application transaction.
     * @throws Throwable If the application transaction, model listeners or persistence fail; retry unchanged.
     */
    public function consume(GameBridgeOperation $operation): void
    {
        $action = HouseAuctionAction::query()->where('bridge_operation_id', $operation->id)->firstOrFail();
        if (in_array($action->kind, ['purchase', 'buy_now'], true)
            && $action->state === 'pending' && $operation->state === 'applied') {
            $this->confirmOwnershipProjection($action);
        }
        $this->database->connection('app')->transaction(function () use ($operation, $action): void {
            $auction = HouseAuction::query()
                ->lockForUpdate()
                ->findOrFail($action->auction_id);
            $action->refresh();
            if ($action->state !== 'pending') {
                return;
            }
            $hold = HouseAuctionHold::query()
                ->lockForUpdate()
                ->findOrFail($action->hold_id);
            if ($operation->state === 'applied') {
                $this->evidence->assert($action, $hold, $operation);
                $this->applyConfirmation($auction, $hold, $action, $operation->result_payload ?? []);
            }
            if ($operation->state === 'rejected') {
                $this->handleRejection($auction, $hold, $action, (string) $operation->result_code);
            }
            $action->update(['state' => $operation->state, 'result_code' => $operation->result_code]);
            if ($auction->pending_command_id === $operation->id) {
                $auction->update(['pending_command_id' => null]);
            }
            $operation->update(['finalized_at' => now(), 'last_error' => null]);
        }, 3);
    }

    /**
     * A confirmed historical purchase must leave the projection at the latest source ownership revision.
     *
     * @throws HouseAuctionException If a complete post-purchase source snapshot has not been published yet.
     * @throws QueryException|ModelNotFoundException If the auction house cannot be read.
     */
    private function confirmOwnershipProjection(HouseAuctionAction $action): void
    {
        $house = HouseAuction::query()->with('house')->findOrFail($action->auction_id)->house;
        if ($house->ownership_revision === null && $action->expected_ownership_revision === null) {
            return;
        }
        if ($this->synchronize->synchronize()->status !== GameSyncStatus::Completed) {
            throw new HouseAuctionException('The game confirmed the purchase; ownership synchronization is pending.');
        }
        $house->refresh();
        $expected = $action->expected_ownership_revision;
        if ($expected !== null && $house->source_missing_at === null
            && ($house->ownership_revision === null || strnatcmp($house->ownership_revision, $expected) <= 0)) {
            throw new HouseAuctionException('The game confirmed the purchase; ownership synchronization is pending.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws QueryException If confirmed financial state or an outbid mail intent cannot be persisted.
     * @throws Throwable If model lifecycle extensions fail in the owning confirmation transaction.
     */
    private function applyConfirmation(
        HouseAuction $auction,
        HouseAuctionHold $hold,
        HouseAuctionAction $action,
        array $data,
    ): void {
        if ($action->kind === 'reserve') {
            $old = HouseAuctionHold::query()->find($auction->leading_hold_id);
            if ($old !== null && $old->id !== $hold->id) {
                $old->update(['state' => 'refund_pending']);
                $this->outbidMail->record($auction, $old, $action->amount);
            }
            $recordedAt = (int) $data['recordedAt'];
            $start = $auction->started_at->timestamp ?? $recordedAt;
            $end = $auction->ends_at->timestamp ?? $start + (int) $auction->terms['durationSeconds'];
            $cap = $auction->maximum_ends_at->timestamp ?? $end + (int) $auction->terms['extensionCapSeconds'];
            $end = $this->bids->calculateDeadline($end, $recordedAt, (int) $auction->terms['antiSnipingSeconds'], $cap);
            $hold->update([
                'state' => 'leading',
                'amount' => $action->amount,
                'guild_external_id' => ($data['guildId'] ?? '0') === '0' ? null : (string) $data['guildId'],
            ]);
            $auction->update([
                'state' => 'open',
                'leading_hold_id' => $hold->id,
                'started_at' => Carbon::createFromTimestampUTC($start),
                'ends_at' => Carbon::createFromTimestampUTC($end),
                'maximum_ends_at' => Carbon::createFromTimestampUTC($cap),
            ]);
        }
        if ($action->kind === 'release') {
            $hold->update(['state' => 'released']);
            $this->sales->recordRefund($auction, $hold);
        }
        if (in_array($action->kind, ['purchase', 'buy_now'], true)) {
            if ($auction->market === 'resale') {
                $this->sales->recordSettlement($auction, $hold, (string) $data['sellerAccountId'], $action->amount);
            }
            $guildId = (string) ($data['guildId'] ?? '0');
            $hold->update(['state' => 'captured', 'amount' => $action->amount,
                'guild_external_id' => $guildId === '0' ? null : $guildId]);
            $this->recordLegacyPurchase($auction, $hold);
            $auction->update([
                'state' => 'settled',
                'leading_hold_id' => $hold->id,
                'active_house_id' => null,
                'finished_at' => now(),
                'result_code' => 'purchased',
            ]);
        }
    }

    /** @throws QueryException If a source without ownership revisions cannot record its purchase projection. */
    private function recordLegacyPurchase(HouseAuction $auction, HouseAuctionHold $hold): void
    {
        $house = GameHouse::query()->lockForUpdate()->findOrFail($auction->house_id);
        if ($house->ownership_revision === null) {
            $house->update([
                'owner_id' => $hold->external_character_id,
                'owner_kind' => 'character',
                'representative_id' => $hold->external_character_id,
                'guild_external_id' => $hold->guild_external_id,
                'first_purchase_price' => $house->first_purchase_price ?? $hold->amount,
                'acquisition_price' => $hold->amount,
                'observed_at' => now(),
            ]);
        }
    }

    /**
     * Release local locks after a confirmed refusal.
     *
     * @throws QueryException If rejection state or related notices cannot be persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If an auction, hold or notice model lifecycle listener fails.
     */
    private function handleRejection(
        HouseAuction $auction,
        HouseAuctionHold $hold,
        HouseAuctionAction $action,
        string $code,
    ): void {
        if (in_array($action->kind, ['reserve', 'buy_now'], true) && $hold->amount === 0) {
            $hold->update(['state' => 'rejected']);
            if ($auction->market === 'primary' && $auction->leading_hold_id === null) {
                $auction->update([
                    'state' => 'cancelled',
                    'active_house_id' => null,
                    'finished_at' => now(),
                    'result_code' => $code,
                ]);
            }
        }
        if ($action->kind === 'purchase' && $code !== 'expired') {
            $this->sales->recordFailedPurchase($auction);
            $auction->update(['state' => 'refunding', 'result_code' => $code]);
        }
        if ($action->kind === 'release' && $code !== 'expired') {
            $hold->update(['state' => 'attention']);
            $auction->update(['state' => 'attention', 'result_code' => $code]);
        }
    }
}
