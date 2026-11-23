<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\InspectGuildLifecycle;
use App\Application\GameGuild\RecordGuildActivity;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseSaleMail;
use App\Models\User;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Records scoped guild notices and mail outbox entries.
 */
final readonly class RecordHouseSaleNotice
{
    public function __construct(
        private RecordGuildActivity $guildActivity,
        private InspectGuildLifecycle $guildSource,
    ) {}

    /**
     * Record mail and game notices for a confirmed guild listing.
     *
     * @throws HouseAuctionException If the source guild or its leader no longer owns the house.
     * @throws GuildActionRejectedException If the guild scope or lifecycle reader is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws QueryException If the source guild, recipients or notices cannot be read or persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If a notice model lifecycle listener fails.
     */
    public function recordPublication(HouseAuction $auction, GameHouse $house, GameGuild $guild): void
    {
        $scope = $house->only(['server_key', 'driver_key', 'driver_profile']);
        $source = $this->guildSource->read($guild);
        if ($source === null || $source->owner !== $house->owner_id || ! $source->ownsGuildHouse) {
            throw new HouseAuctionException('The guild or its current leader has changed.');
        }
        $accounts = array_values(array_unique(array_column($source->members, 'account')));
        $links = UserGameAccountLink::query()->where($scope)->where('status', GameAccountLinkStatus::Active)
            ->whereIn('external_account_id', $accounts)->get();
        foreach ($links as $link) {
            $this->record($auction, $link, 'guild_listing');
        }
        $this->guildActivity->houseSale($guild, $auction->id, $house->name, 'house_sale_listed');
    }

    /**
     * Record cancellation and notify eligible recipients of their refund or listing status.
     *
     * @throws QueryException If the cancellation, refund or notice cannot be read or persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If an auction, hold or notice model lifecycle listener fails.
     */
    public function cancel(HouseAuction $auction): void
    {
        foreach ($auction->holds()->where('state', 'leading')->get() as $hold) {
            $hold->update(['state' => 'refund_pending']);
            if ($auction->market === 'resale') {
                $this->recordAccount($auction, $hold->external_account_id, 'refund_pending');
            }
        }
        if ($auction->market === 'resale' && $auction->published_at !== null) {
            $this->recordAccount($auction, $auction->seller_account_id, 'cancelled');
            $this->recordGuildCancellation($auction);
        }
    }

    /** @throws QueryException|Throwable If a scoped recipient or notice cannot be recorded. */
    public function recordAccount(HouseAuction $auction, ?string $accountId, string $event): void
    {
        $scope = $auction->house->only(['server_key', 'driver_key', 'driver_profile']);
        $link = UserGameAccountLink::query()->where($scope)->where('status', GameAccountLinkStatus::Active)
            ->where('external_account_id', $accountId)->first();
        if ($link !== null) {
            $this->record($auction, $link, $event);
        }
    }

    /** @throws QueryException If the verified recipient snapshot cannot be persisted. */
    private function record(HouseAuction $auction, UserGameAccountLink $link, string $event): void
    {
        $user = User::query()->whereNotNull('email_verified_at')->find($link->user_id);
        if ($user !== null) {
            HouseSaleMail::query()->firstOrCreate(['auction_id' => $auction->id, 'user_id' => $user->id,
                'event' => $event], ['link_id' => $link->id, 'recipient_email' => $user->email,
                    'house_name' => $auction->house->name]);
        }
    }

    /**
     * Send a game notice to the guild that originally published the listing.
     *
     * @throws QueryException If the original guild or its notice cannot be read or persisted.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If an outbox model lifecycle listener fails.
     */
    private function recordGuildCancellation(HouseAuction $auction): void
    {
        if ($auction->seller_guild_id === null) {
            return;
        }
        $guild = GameGuild::query()->where($auction->house->only(['server_key', 'driver_key', 'driver_profile']))
            ->where('external_id', $auction->seller_guild_id)
            ->where('source_created_at', $auction->seller_guild_birth)
            ->whereNull('source_missing_at')
            ->whereNull('deleted_at')
            ->first();
        if ($guild !== null) {
            $this->guildActivity->houseSale($guild, $auction->id, $auction->house->name, 'house_sale_cancelled');
        }
    }
}
