<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class AuthorizeHouseSaleListing
{
    public function __construct(
        private HouseConfiguration $configuration,
        private RateLimiter $limiter,
        private GuildLifecycleGuard $guilds,
        private HouseSaleListingLimit $listingLimit,
    ) {}

    /** @throws HouseAuctionException If the actor exceeds the confirmation attempt budget. */
    public function assertAuthenticationRate(User $user): void
    {
        $key = 'house-sale-auth:'.$user->id;
        if ($this->limiter->tooManyAttempts($key, 10)) {
            throw new HouseAuctionException('Too many house sale attempts. Try again later.');
        }
        $this->limiter->hit($key, 60);
    }

    /**
     * Check the account and guild quotas before creating the listing.
     *
     * @throws HouseAuctionException|QueryException|InvalidArgumentException If quota admission fails.
     */
    public function assertCanCreateListing(GameCharacter $character, ?GameGuild $guild): void
    {
        $this->listingLimit->assertAvailable($character->external_account_id, $guild?->external_id);
    }

    /** @throws ModelNotFoundException|QueryException If the scoped source projection is absent or unavailable. */
    public function getLockedHouse(int $id): GameHouse
    {
        return GameHouse::query()->where($this->configuration->getScope())
            ->whereNull('source_missing_at')->lockForUpdate()->findOrFail($id);
    }

    /** @throws Throwable If the current character or explicit guild tenure cannot authorize this sale. */
    public function getSellingGuild(GameHouse $house, GameCharacter $character): ?GameGuild
    {
        if ($house->owner_id !== $character->external_character_id || $house->ownership_revision === null
            || $house->native_bid_end !== 0 || $house->market_held) {
            throw new HouseAuctionException('Only the current verified owner can sell this house.');
        }
        if ($house->guild_external_id === null && ($house->source_type ?? $house->local_type) !== 'guild_house') {
            return null;
        }
        $guild = GameGuild::query()->where($this->configuration->getScope())
            ->where('external_id', $house->guild_external_id)->where('leader_id', $character->external_character_id)
            ->whereNull('source_missing_at')->whereNull('deleted_at')->lockForUpdate()->first();
        if ($guild === null || $house->acquisition_operation_id === null) {
            throw new HouseAuctionException('Only the current leader can list a confirmed guild house.');
        }
        $this->assertGuildCanSell($guild);

        return $guild;
    }

    /** @throws HouseAuctionException|QueryException If moderation or lifecycle guards reject the sale. */
    private function assertGuildCanSell(GameGuild $guild): void
    {
        try {
            $this->guilds->mutable($guild);
        } catch (GuildActionRejectedException $exception) {
            throw new HouseAuctionException($exception->getMessage(), previous: $exception);
        }
    }
}
