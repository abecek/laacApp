<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameHouse\SynchronizeHouses;
use App\Domain\GameDriver\GameSyncStatus;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PublishHouseSale
{
    public function __construct(
        private HouseAuctionAccess $access,
        private GameBridgeConnection $bridge,
        private SynchronizeHouses $synchronize,
        private RecordHouseSaleNotice $notices,
    ) {}

    /** @throws Throwable If new portal/source work is blocked or availability cannot be checked. */
    public function assertMarketAvailable(): void
    {
        $this->access->requireWrites();
        $missingCapability = 'The game server has not enabled player house sales.';
        $this->bridge->requireOperation('house.sale.reserve.v1', $missingCapability);
        $this->bridge->requireOperation('house.sale.settle.v1', $missingCapability);
        $this->bridge->requireOperation('house.release.v1');
        $this->refreshHouses();
    }

    /** @throws HouseAuctionException If a complete current source publication is unavailable. */
    public function refreshHouses(): void
    {
        if ($this->synchronize->synchronize()->status !== GameSyncStatus::Completed) {
            throw new HouseAuctionException('Current game house ownership could not be verified.');
        }
    }

    /** @throws Throwable If publication or its durable notice fails. */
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
        }
    }

    /** @throws QueryException|Throwable If an owner's published withdrawal cannot be recorded. */
    public function recordWithdrawal(HouseAuction $auction): void
    {
        $this->notices->cancel($auction);
    }
}
