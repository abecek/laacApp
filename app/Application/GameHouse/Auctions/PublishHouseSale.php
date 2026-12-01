<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\SynchronizeHouses;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameDriver\GameSyncStatus;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates publication across the portal and source.
 */
final readonly class PublishHouseSale
{
    public function __construct(
        private HouseAuctionAccess $access,
        private GameBridgeConnection $bridge,
        private SynchronizeHouses $synchronize,
        private RecordHouseSaleNotice $notices,
        private QueueHouseListingFee $feeCommands,
        private HouseListingFee $fees,
    ) {}

    /**
     * Verify that the portal and live source allow publication before the listing transaction.
     *
     * @throws HouseAuctionException If sale writes or current ownership verification are unavailable.
     * @throws GameBridgeException If the bridge or a required operation is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws InvalidArgumentException If the sale mode or source scope is invalid.
     * @throws QueryException If synchronization diagnostics cannot be persisted.
     * @throws Throwable If the cache backend fails while acquiring or releasing the synchronization lock.
     */
    public function assertMarketAvailable(): void
    {
        $this->access->requireWrites();
        $missingCapability = 'The game server has not enabled player house sales.';
        $this->bridge->requireOperation('house.sale.reserve.v1', $missingCapability);
        $this->bridge->requireOperation('house.sale.settle.v1', $missingCapability);
        $this->bridge->requireOperation('house.release.v1');
        $this->refreshHouses();
    }

    /**
     * Resolve and verify the owner’s confirmed amount before saving any fee intent.
     *
     * @param  array{mode: string, rate: int, area: int, amount: int}|null  $expected
     * @return array{mode: string, rate: int, area: int, amount: int}|null
     *
     * @throws HouseAuctionException If the quote is invalid or changed since it was confirmed.
     * @throws GameBridgeException|GameDriverOperationException If the source cannot handle the fee.
     */
    public function confirmFeeQuote(GameHouse $house, ?array $expected): ?array
    {
        $fee = $this->fees->quote($house);
        if ($fee !== $expected) {
            throw new HouseAuctionException('The listing fee changed. Close this dialog and review the new fee.');
        }
        if ($fee !== null) {
            $this->fees->requireOperations();
        }

        return $fee;
    }

    /**
     * Refresh the source projection before acting on a listing.
     *
     * @throws HouseAuctionException If a complete current source publication is unavailable.
     * @throws InvalidArgumentException If the source scope or lock configuration is invalid.
     * @throws QueryException If synchronization diagnostics cannot be persisted.
     * @throws Throwable If the cache backend fails while acquiring or releasing the synchronization lock.
     */
    public function refreshHouses(): void
    {
        if ($this->synchronize->synchronize()->status !== GameSyncStatus::Completed) {
            throw new HouseAuctionException('Current game house ownership could not be verified.');
        }
    }

    /**
     * Start publication within the owner’s transaction, holding paid listings until source capture.
     *
     * @throws Throwable If the listing cannot be published or its fee command cannot be recorded.
     */
    public function startPersonalSale(HouseAuction $auction, GameHouse $house): void
    {
        if ($auction->listing_fee !== null) {
            $this->feeCommands->queue($auction, 'fee_reserve');

            return;
        }
        $this->publish($auction, $house, null);
    }

    /**
     * Publish the listing and record its notice in the caller's transaction.
     *
     * @throws HouseAuctionException If the current guild leader cannot publish the house.
     * @throws GuildActionRejectedException If the guild scope or lifecycle reader is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws QueryException If the listing or its notice cannot be read or persisted.
     * @throws JsonEncodingException|JsonException If a notice payload cannot be encoded.
     * @throws Throwable If an auction or notice model lifecycle listener fails.
     */
    public function publish(HouseAuction $auction, GameHouse $house, ?GameGuild $guild): void
    {
        if ($auction->published_at !== null) {
            $auction->update(['state' => 'open']);

            return;
        }
        $started = now();
        $ends = $started->copy()->addSeconds((int) $auction->terms['durationSeconds']);
        $cap = $ends->copy()->addSeconds((int) $auction->terms['extensionCapSeconds']);
        $auction->update(['state' => 'open', 'published_at' => $started, 'started_at' => $started,
            'ends_at' => $ends, 'maximum_ends_at' => $cap]);
        if ($guild !== null) {
            $this->notices->recordPublication($auction, $house, $guild);

            return;
        }
        $this->notices->recordPersonalPublication($auction, $house);
    }

    /**
     * Record the owner's withdrawal and associated notices.
     *
     * @throws QueryException If the withdrawal or notice cannot be read or persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If an auction or notice model lifecycle listener fails.
     */
    public function recordWithdrawal(HouseAuction $auction): void
    {
        $this->notices->cancel($auction);
    }
}
