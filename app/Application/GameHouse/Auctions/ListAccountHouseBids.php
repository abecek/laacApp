<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\HouseConfiguration;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ListAccountHouseBids
{
    private const int MAXIMUM_ENTRIES = 20;

    public function __construct(private HouseConfiguration $configuration) {}

    /**
     * Bound the account summary to 20 reservations, ordered by their latest submitted bid (including increases).
     * This display limit never deletes financial evidence or hides it from administrative journals.
     *
     * @return array{holds: Collection<int, HouseAuctionHold>,
     *     auctions: Collection<int, HouseAuction>, visibleBids: int}
     *
     * @throws QueryException If the local account history cannot be read.
     * @throws InvalidArgumentException If the configured visible row count is outside 1..20.
     */
    public function read(User $user): array
    {
        $houseIds = GameHouse::query()
            ->where($this->configuration->getScope())
            ->select('id');
        $auctionIds = HouseAuction::query()
            ->whereIn('house_id', $houseIds)
            ->select('id');
        $latestBid = HouseAuctionAction::query()
            ->select('id')
            ->where('kind', 'reserve')
            ->whereColumn('hold_id', 'house_auction_holds.id')
            ->latest('id')
            ->limit(1);
        $holds = HouseAuctionHold::query()
            ->where('user_id', $user->id)
            ->whereIn('auction_id', $auctionIds)
            ->with(['character', 'latestBid'])
            ->orderByDesc($latestBid)
            ->latest('id')
            ->limit(self::MAXIMUM_ENTRIES)
            ->get();
        $auctions = HouseAuction::query()
            ->with('house')
            ->whereIn('id', $holds->pluck('auction_id'))
            ->get()
            ->keyBy('id');

        return [
            'holds' => $holds,
            'auctions' => $auctions,
            'visibleBids' => $this->configuration->getIntegerConfigValue(
                'account_bids_visible_rows', self::MAXIMUM_ENTRIES,
            ),
        ];
    }
}
