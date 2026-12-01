<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use JsonException;
use PDOException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") The maintenance orchestrator coordinates durable boundaries.
 */
final readonly class AdvanceHouseAuctions
{
    public function __construct(
        private HouseConfiguration $configuration,
        private QueueHouseAuctionCommand $commands,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
        private HouseAuctionAccess $access,
        private HouseSalePolicy $sales,
        private RecordHouseSaleNotice $notices,
    ) {}

    /**
     * Recover already-authorized financial work even when public pages or new bids have been disabled.
     * A failing item cannot starve later work; all source retries retain the immutable command identity.
     *
     * @throws QueryException If the local maintenance queues or reconciliation diagnostics cannot be read/written.
     * @throws ModelNotFoundException If an operation disappears before reconciliation diagnostics are saved.
     * @throws Throwable If reconciliation model listeners or reporting a failure itself fail.
     */
    public function run(): void
    {
        $scope = $this->configuration->getScope();
        $houseIds = GameHouse::query()->where($scope)->select('id');
        $auctionIds = HouseAuction::query()->whereIn('house_id', $houseIds)->select('id');
        $commandIds = HouseAuctionAction::query()
            ->whereIn('auction_id', $auctionIds)
            ->select('bridge_operation_id');
        $commands = GameBridgeOperation::query()
            ->whereNull('finalized_at')
            ->whereIn('id', $commandIds)
            ->orderBy('checked_at')
            ->orderBy('id')
            ->limit(100)
            ->get();
        foreach ($commands as $command) {
            $this->reconcile->run($command);
        }
        $this->processPublicationNotices($scope);
        $refundAuctions = HouseAuctionHold::query()
            ->select('auction_id')
            ->where('state', 'refund_pending');
        $auctions = HouseAuction::query()
            ->whereIn('house_id', $houseIds)
            ->where(fn (Builder $work) => $work->whereNotNull('active_house_id')->orWhereIn('id', $refundAuctions))
            ->whereNull('pending_command_id')
            ->orderBy('updated_at')
            ->limit(100)
            ->get();
        foreach ($auctions as $auction) {
            try {
                $this->advance($auction->id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Reconcile nonfinancial notices in their own batch so they cannot delay settlement.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException|ModelNotFoundException If the scheduled notices cannot be read or reconciled.
     * @throws Throwable If a reconciliation diagnostic listener fails.
     */
    private function processPublicationNotices(array $scope): void
    {
        $notices = GameBridgeOperation::query()->where($scope)
            ->where('operation', RecordHouseSaleNotice::PERSONAL_PUBLICATION_OPERATION)
            ->whereNull('finalized_at')->orderBy('checked_at')->orderBy('id')->limit(100)->get();
        foreach ($notices as $notice) {
            $this->reconcile->run($notice);
        }
    }

    /**
     * Create settlement/refund intents under the auction lock; run() isolates each auction's failure.
     *
     * @throws QueryException|ModelNotFoundException If locked financial state cannot be read or persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws PDOException If the intent transaction cannot begin, commit or roll back.
     * @throws GameBridgeException|GameDriverOperationException If a required source operation is unavailable.
     * @throws HouseAuctionException|JsonException If an immutable financial intent cannot be built.
     * @throws Throwable If model or transaction lifecycle extensions propagate another failure.
     */
    private function advance(int $id): void
    {
        $this->database->connection('app')->transaction(function () use ($id): void {
            $auction = HouseAuction::query()->lockForUpdate()->findOrFail($id);
            if ($auction->pending_command_id !== null) {
                return;
            }
            $this->invalidateUnavailable($auction);
            $this->releaseRestrictedBidder($auction);
            $this->queueRefunds($auction);
            if ($auction->state === 'refunding' && ! HouseAuctionHold::query()->where('auction_id', $id)
                ->whereNotIn('state', ['released', 'rejected'])->exists()) {
                $auction->update(['state' => 'cancelled', 'active_house_id' => null, 'finished_at' => now()]);
            }
            $this->queuePurchase($auction);
            $auction->touch();
        }, 3);
    }

    /**
     * @throws QueryException If the source change or its refund obligations cannot be recorded.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If model lifecycle extensions fail while recording cancellation or refund notices.
     */
    private function invalidateUnavailable(HouseAuction $auction): void
    {
        if (! in_array($auction->state, ['open', 'settling', 'awaiting_approval'], true)) {
            return;
        }
        $house = $auction->house;
        $unavailable = $auction->market === 'resale' ? ! $this->sales->isCurrentOwnership($house, $auction)
            : ($house->source_missing_at !== null || $house->owner_id !== null || $house->market_held);
        $sellerRestricted = $this->access->isSellerGuildRestricted($auction);
        if ($unavailable || $sellerRestricted) {
            $auction->update(['state' => 'refunding',
                'result_code' => $sellerRestricted ? 'guild_name_required' : 'source_changed']);
            $this->notices->cancel($auction);
        }
    }

    /** Release a held guild leader's bid without cancelling another owner's listing. */
    private function releaseRestrictedBidder(HouseAuction $auction): void
    {
        if (! in_array($auction->state, ['open', 'settling'], true) || $auction->leading_hold_id === null) {
            return;
        }
        $house = $auction->house;
        if (($house->source_type ?? $house->local_type) !== 'guild_house') {
            return;
        }
        $hold = HouseAuctionHold::query()->findOrFail($auction->leading_hold_id);
        $character = GameCharacter::query()->find($hold->character_id);
        if ($character === null || ! $this->access->isGuildLeaderRestricted($character)) {
            return;
        }
        $hold->update(['state' => 'refund_pending']);
        $auction->update(['leading_hold_id' => null, 'state' => 'open']);
        $this->notices->recordAccount($auction, $hold->external_account_id, 'refund_pending');
    }

    /**
     * Queue bounded immutable refunds without replaying already-pending release commands.
     *
     * @throws QueryException If refund reservations or immutable commands cannot be read/persisted.
     * @throws GameBridgeException|GameDriverOperationException If source release support is unavailable.
     * @throws HouseAuctionException|JsonException If a financial command cannot be constructed.
     * @throws Throwable If model lifecycle extensions fail while creating release commands.
     */
    private function queueRefunds(HouseAuction $auction): void
    {
        $pendingReleaseHolds = HouseAuctionAction::query()
            ->select('hold_id')
            ->whereNotNull('hold_id')
            ->where('kind', 'release')
            ->where('state', 'pending');
        $refunds = HouseAuctionHold::query()
            ->where('auction_id', $auction->id)
            ->where('state', 'refund_pending')
            ->whereNotIn('id', $pendingReleaseHolds)
            ->orderBy('id')
            ->limit(25)
            ->get();
        foreach ($refunds as $hold) {
            if (! HouseAuctionAction::query()->where('hold_id', $hold->id)->where('kind', 'release')
                ->where('state', 'pending')->exists()) {
                $this->bridge->requireOperation('house.release.v1');
                $this->commands->queue($auction, $hold, 'release', $hold->amount);
            }
        }
    }

    /**
     * Authorize due purchases against the current owner/limits before asking TFS to settle them.
     *
     * @throws QueryException|ModelNotFoundException If bidder state or the purchase intent cannot be read/persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws GameBridgeException|GameDriverOperationException If source purchase support is unavailable.
     * @throws HouseAuctionException|JsonException If a financial command cannot be constructed.
     * @throws Throwable If model lifecycle extensions fail while creating a purchase/refund intent.
     */
    private function queuePurchase(HouseAuction $auction): void
    {
        if ($this->isDueWithoutWinner($auction)) {
            $auction->update(['state' => 'expired', 'active_house_id' => null,
                'finished_at' => now(), 'result_code' => 'no_bids']);

            return;
        }
        if ($auction->state === 'settling' || ($auction->state === 'open' && $this->isDue($auction))) {
            $hold = HouseAuctionHold::query()->findOrFail($auction->leading_hold_id);
            try {
                $user = User::query()->find($hold->user_id);
                if ($user === null) {
                    throw new HouseAuctionException('The bidder account is unavailable.');
                }
                $character = $this->access->getCharacter($user, $hold->character_id);
                $this->access->assertCapacity($character, $auction);
            } catch (HouseAuctionException) {
                $this->notices->cancel($auction);
                $auction->update(['state' => 'refunding', 'result_code' => 'bidder_ineligible']);

                return;
            }
            $operation = $auction->market === 'resale' ? 'house.sale.settle.v1' : 'house.purchase.v1';
            $this->bridge->requireOperation($operation);
            $this->commands->queue($auction, $hold, 'purchase', $hold->amount);
            $auction->update(['state' => 'settling']);
        }
    }

    /** Confirmed bids are optional for published resales and a pending edit keeps its original deadline. */
    private function isDueWithoutWinner(HouseAuction $auction): bool
    {
        return $auction->leading_hold_id === null && in_array($auction->state, ['open', 'awaiting_approval'], true)
            && $this->isDue($auction);
    }

    private function isDue(HouseAuction $auction): bool
    {
        return $auction->ends_at !== null && ! $auction->ends_at->isFuture();
    }
}
