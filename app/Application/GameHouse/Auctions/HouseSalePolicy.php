<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use Illuminate\Database\QueryException;

final class HouseSalePolicy
{
    /**
     * Convert submitted prices without ever rounding or accepting overflowing amounts.
     *
     * @return array{int, int|null}
     *
     * @throws HouseAuctionException If a price is invalid or Buy Now is below the minimum.
     */
    public function getPrices(string $minimum, string $buyNow): array
    {
        $minimum = $this->getGold($minimum);
        $buyNow = $buyNow === '' ? null : $this->getGold($buyNow);
        if ($buyNow !== null && $buyNow < $minimum) {
            throw new HouseAuctionException('Buy Now must be at least the starting price.');
        }

        return [$minimum, $buyNow];
    }

    /** Match a character tenure or an explicit guild acquisition that survives changing its representative. */
    public function isCurrentOwnership(GameHouse $house, HouseAuction $auction): bool
    {
        if (! $this->isOwnedMarketHouse($house)) {
            return false;
        }
        if ($auction->seller_guild_id !== null) {
            return $house->guild_external_id === $auction->seller_guild_id
                && $auction->seller_acquisition_operation_id !== null
                && $house->acquisition_operation_id === $auction->seller_acquisition_operation_id;
        }

        return $auction->seller_ownership_revision !== null
            && $house->ownership_revision === $auction->seller_ownership_revision
            && $house->owner_id === $auction->seller_guid;
    }

    /**
     * Check whether a new listing can be submitted for this ownership.
     *
     * @throws QueryException If the bill or ownership case cannot be read.
     */
    public function canSellHouse(GameHouse $house): bool
    {
        return $this->isOwnedMarketHouse($house) && ! $this->hasHousingRestrictions($house);
    }

    /**
     * A new listing cannot bypass an outstanding rent or possession workflow.
     *
     * @throws HouseAuctionException If the house has outstanding charges or an ownership hold.
     * @throws QueryException If the bill or ownership case cannot be read.
     */
    public function assertHousingChargesSettled(GameHouse $house): void
    {
        if ($this->hasHousingRestrictions($house)) {
            throw new HouseAuctionException(
                'Resolve overdue rent or ownership restrictions before selling this house.',
            );
        }
    }

    /** Check whether the current owner can edit or cancel a resale without affecting pending bids. */
    public function canEdit(GameHouse $house, HouseAuction $auction): bool
    {
        return $auction->market === 'resale' && $auction->active_house_id !== null
            && $auction->pending_command_id === null && $auction->leading_hold_id === null
            && in_array($auction->state, ['open', 'awaiting_approval'], true)
            && ($auction->ends_at === null || $auction->ends_at->isFuture())
            && $this->isCurrentOwnership($house, $auction);
    }

    /** A confirmed bid at or above the fixed price ends the Buy Now option. */
    public function isBuyNowAvailable(HouseAuction $auction, ?HouseAuctionHold $leading): bool
    {
        return $auction->market === 'resale' && $auction->buy_now_price !== null
            && ($leading === null || $leading->amount < $auction->buy_now_price);
    }

    /**
     * An outstanding debit, arrears or an ownership hold blocks new listings.
     *
     * @throws QueryException If the bill or ownership case cannot be read.
     */
    private function hasHousingRestrictions(GameHouse $house): bool
    {
        $bill = $house->activeRentBill()->where(fn ($query) => $query
            ->whereIn('state', ['overdue', 'review', 'awaiting_repossession'])
            ->orWhereNotNull('pending_command_id'));

        return $bill->exists()
            || $house->possessionCases()->whereIn('state', ['protected', 'pending', 'review'])->exists();
    }

    private function isOwnedMarketHouse(GameHouse $house): bool
    {
        return $house->source_missing_at === null && $house->native_bid_end === 0 && $house->owner_id !== null
            && ! $house->market_held;
    }

    /** @throws HouseAuctionException If the amount is not a positive integer in the supported range. */
    private function getGold(string $amount): int
    {
        $parsed = preg_match('/^[1-9][0-9]{0,18}$/D', $amount) ? filter_var($amount, FILTER_VALIDATE_INT) : false;
        if (! is_int($parsed)) {
            throw new HouseAuctionException('Enter a positive whole-number gold amount.');
        }

        return $parsed;
    }

    /** Hold the primary market closed until repossession is published. */
    public function isPrimaryMarketAvailable(GameHouse $house): bool
    {
        return $house->owner_id === null && $house->native_bid_end === 0 && ! $house->market_held
            && ! $house->possessionCases()->where('state', 'pending')->exists();
    }
}
