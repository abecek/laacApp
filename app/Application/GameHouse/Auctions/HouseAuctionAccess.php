<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final readonly class HouseAuctionAccess
{
    public function __construct(private HouseConfiguration $configuration) {}

    /**
     * Ownership is resolved from the active link, never from a posted account ID. TFS rechecks live premium/level.
     *
     * @throws HouseAuctionException If the actor or character cannot acquire a house.
     * @throws QueryException If identity, holds or house ownership cannot be read.
     */
    public function getCharacter(User $user, int $id): GameCharacter
    {
        $this->assertActor($user);
        $link = $user->gameAccountLinks()
            ->where($this->configuration->getScope())
            ->where('status', GameAccountLinkStatus::Active)
            ->first();
        $character = GameCharacter::query()
            ->where($this->configuration->getScope())
            ->find($id);
        if ($link === null || $link->external_account_id === null || $character === null) {
            throw new HouseAuctionException('This character is unavailable or does not belong to your account.');
        }
        $this->assertCharacter($character, $link->external_account_id);

        return $character;
    }

    /**
     * Serialize calls with the actor/character lock; reserve ownership capacity before money leaves the bank.
     *
     * @throws HouseAuctionException If level or existing ownership/reservations exceed the frozen limits.
     * @throws QueryException If the scoped capacity calculation cannot be read.
     */
    public function assertCapacity(GameCharacter $character, HouseAuction $auction): void
    {
        if ($this->isSellerGuildRestricted($auction)) {
            throw new HouseAuctionException('The selling guild must change its name before the sale can proceed.');
        }
        $terms = $auction->terms;
        if ($character->level < (int) $terms['minimumLevel']) {
            throw new HouseAuctionException('This character does not meet the minimum house auction level.');
        }
        $house = $auction->house;
        $guildHouse = ($house->source_type ?? $house->local_type) === 'guild_house';
        if ($guildHouse && $this->isGuildLeaderRestricted($character)) {
            throw new HouseAuctionException('Your guild must change its name before buying a guild house.');
        }
        $separate = ! $terms['guildSharedLimit'];
        $type = $guildHouse ? 'guild_house' : 'house';
        $scope = $this->configuration->getScope();
        $characters = GameCharacter::query()
            ->where($scope)
            ->where('external_account_id', $character->external_account_id)
            ->pluck('external_character_id');
        $houseIds = GameHouse::query()->where($scope)->select('id');
        $auctionIds = HouseAuction::query()->whereIn('house_id', $houseIds)->select('id');
        $owned = GameHouse::query()->where($scope)->whereNotNull('owner_id');
        $reserved = HouseAuctionHold::query()
            ->where('external_account_id', $character->external_account_id)
            ->whereNotIn('state', ['released', 'rejected', 'captured'])
            ->where('auction_id', '!=', $auction->id)
            ->whereIn('auction_id', $auctionIds);
        if ($separate) {
            $owned->whereRaw('COALESCE(source_type, local_type) = ?', [$type]);
            $typedHouseIds = GameHouse::query()
                ->whereRaw('COALESCE(source_type, local_type) = ?', [$type])
                ->select('id');
            $typedAuctionIds = HouseAuction::query()->whereIn('house_id', $typedHouseIds)->select('id');
            $reserved->whereIn('auction_id', $typedAuctionIds);
        }
        [$charMaximum, $accMaximum] = $this->getLimits($terms, $guildHouse);
        $charOwned = (clone $owned)->where('owner_id', $character->external_character_id)->count();
        $charHeld = (clone $reserved)->where('character_id', $character->id)->count();
        $accountUsed = $owned->whereIn('owner_id', $characters)->count() + $reserved->count();
        if ($charOwned + $charHeld >= $charMaximum
            || $accountUsed >= $accMaximum) {
            throw new HouseAuctionException('The house ownership or active-bid limit has been reached.');
        }
        $this->assertRefundCapacity(
            $character,
            $auction,
            $charMaximum - $charOwned - $charHeld,
            $accMaximum - $accountUsed,
        );
    }

    /** Block publication or bids against the held selling guild incarnation. */
    public function isSellerGuildRestricted(HouseAuction $auction): bool
    {
        return $auction->seller_guild_id !== null && GameGuild::query()->where($this->configuration->getScope())
            ->where('external_id', $auction->seller_guild_id)->where('source_created_at', $auction->seller_guild_birth)
            ->lockForUpdate()->first(['name_hold_operation_id'])?->name_hold_operation_id !== null;
    }

    /** Check the current source-scoped guild leader, independent of public character visibility. */
    public function isGuildLeaderRestricted(GameCharacter $character): bool
    {
        return GameGuild::query()->where($this->configuration->getScope())
            ->where('leader_id', $character->external_character_id)
            ->whereNull('source_missing_at')->whereNull('deleted_at')
            ->lockForUpdate()->first(['name_hold_operation_id'])?->name_hold_operation_id !== null;
    }

    /** @throws HouseAuctionException|InvalidArgumentException If new portal writes are disabled or misconfigured. */
    public function requireWrites(): void
    {
        if (! $this->configuration->isEnabled() || $this->configuration->getMode() !== 'read_write') {
            throw new HouseAuctionException('House bidding is disabled.');
        }
    }

    /**
     * Explain temporary capacity held by an outbid reservation before sending another request to TFS.
     *
     * @throws HouseAuctionException If an unconfirmed refund consumes the remaining ownership capacity.
     * @throws QueryException If reservations awaiting a refund cannot be read.
     */
    private function assertRefundCapacity(
        GameCharacter $character,
        HouseAuction $auction,
        int $characterRemaining,
        int $accountRemaining,
    ): void {
        $refunds = HouseAuctionHold::query()
            ->where('auction_id', $auction->id)
            ->where('external_account_id', $character->external_account_id)
            ->whereIn('state', ['refund_pending', 'attention']);
        if ((clone $refunds)->where('character_id', $character->id)->count() >= $characterRemaining
            || $refunds->count() >= $accountRemaining) {
            throw new HouseAuctionException(
                'Please wait for your previous bid to be refunded before bidding again.'
            );
        }
    }

    /** @throws HouseAuctionException If a portal restriction forbids new acquisitions. */
    private function assertActor(User $user): void
    {
        if ($user->status !== PublicUserStatus::Active || $user->email_verified_at === null) {
            throw new HouseAuctionException('Only verified, active accounts can bid on houses.');
        }
    }

    /** @throws HouseAuctionException If source identity or a protected/deleted character cannot bid. */
    private function assertCharacter(GameCharacter $character, string $accountId): void
    {
        if ($character->external_account_id !== $accountId || $character->privileged
            || $character->deletion_pending || $character->source_missing_at !== null) {
            throw new HouseAuctionException('This character is unavailable or does not belong to your account.');
        }
    }

    /**
     * @param  array<string, int|bool|string>  $terms
     * @return array{int, int}
     */
    private function getLimits(array $terms, bool $guildHouse): array
    {
        if ($guildHouse && ! $terms['guildSharedLimit']) {
            return [(int) $terms['maximumGuildChar'], (int) $terms['maximumGuildAccount']];
        }

        return [(int) $terms['maximumPerCharacter'], (int) $terms['maximumPerAccount']];
    }
}
