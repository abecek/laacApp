<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\Auth\ConfirmPublicUserCredentials;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use SensitiveParameter;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class AuthorizeHouseAuctionBuyer
{
    public function __construct(
        private RateLimiter $limiter,
        private HouseConfiguration $configuration,
        private HouseSalePolicy $sales,
        private ConfirmPublicUserCredentials $credentials,
    ) {}

    /** @throws HouseAuctionException|Throwable If the per-user write budget is exhausted or unavailable. */
    public function assertRate(User $actor): void
    {
        $key = 'house-bids:'.$actor->id;
        if ($this->limiter->tooManyAttempts($key, 10)) {
            throw new HouseAuctionException('Too many house bids. Please try again later.');
        }
        $this->limiter->hit($key, 60);
    }

    /**
     * Recheck the primary market under the caller's house lock.
     *
     * @throws HouseAuctionException If the house is no longer available for a primary auction.
     * @throws QueryException If a pending ownership disposition cannot be read.
     */
    public function assertPrimaryAvailable(GameHouse $house): void
    {
        if ($house->source_missing_at !== null || ! $this->sales->isPrimaryMarketAvailable($house)) {
            throw new HouseAuctionException('This house is not available for a primary auction.');
        }
    }

    /** @throws HouseAuctionException|QueryException If the current seller or account cannot be verified. */
    public function assertResale(GameHouse $house, HouseAuction $auction, GameCharacter $character): void
    {
        if (! $this->sales->isCurrentOwnership($house, $auction)) {
            throw new HouseAuctionException('This house sale no longer matches the current owner.');
        }
        if (! $this->isBuyerAccountDifferent($house, $auction, $character)) {
            throw new HouseAuctionException('You cannot buy a house from your own game account.');
        }
    }

    /** @throws QueryException If the current guild representative's account cannot be read. */
    public function isBuyerAccountDifferent(GameHouse $house, HouseAuction $auction, GameCharacter $character): bool
    {
        $ownerAccount = $auction->seller_guild_id === null ? $auction->seller_account_id : GameCharacter::query()
            ->where($this->configuration->getScope())
            ->where('external_character_id', $house->owner_id)
            ->value('external_account_id');

        return $ownerAccount !== null && (string) $ownerAccount !== $character->external_account_id;
    }

    /**
     * @param  array{int, string, string, int|null}|null  $confirmation
     *
     * @throws Throwable If the currently quoted fixed price or fresh credentials do not authorize purchase.
     */
    public function getConfirmedPrice(
        User $user,
        HouseAuction $auction,
        ?HouseAuctionHold $leading,
        #[SensitiveParameter] ?array $confirmation,
    ): int {
        $price = $auction->buy_now_price;
        if ($confirmation === null || $auction->listing_revision !== $confirmation[0]
            || ($confirmation[3] !== null && $auction->id !== $confirmation[3])
            || $price === null || ! $this->sales->isBuyNowAvailable($auction, $leading)) {
            throw new HouseAuctionException('Buy Now is unavailable or the sale terms changed.');
        }
        $this->credentials->assertCurrent($user, $confirmation[1], $confirmation[2]);

        return $price;
    }
}
