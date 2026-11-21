<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ReadHouseBidHistory
{
    private const int PER_PAGE = 5;

    private const int MAXIMUM_PAGE = 100_000;

    /**
     * Return actual submissions/increases, not reservation summaries, for this actor and active auction only.
     * The caller resolves the house/auction through the current driver scope before entering this reader.
     *
     * @return LengthAwarePaginator<int, HouseAuctionAction>|null
     *
     * @throws QueryException If the private local bid journal cannot be read.
     */
    public function getPage(?User $user, ?HouseAuction $auction, int $page): ?LengthAwarePaginator
    {
        if ($user === null || $auction === null || $auction->active_house_id === null
            || ! in_array($auction->state, ['awaiting_bid', 'open', 'settling'], true)) {
            return null;
        }

        $currentPage = max(1, min(self::MAXIMUM_PAGE, $page));
        $ownedHoldIds = HouseAuctionHold::query()
            ->select('id')
            ->where('auction_id', $auction->id)
            ->where('user_id', $user->id);

        return HouseAuctionAction::query()
            ->where('auction_id', $auction->id)
            ->where('kind', 'reserve')
            ->whereIn('hold_id', $ownedHoldIds)
            ->with(['hold.character', 'hold.latestAcceptedBid'])
            ->latest('id')
            ->paginate(self::PER_PAGE, ['*'], 'houseBidHistoryPage', $currentPage);
    }
}
