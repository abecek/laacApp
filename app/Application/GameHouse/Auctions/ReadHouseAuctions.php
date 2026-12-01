<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameHouse\HouseBidPolicy;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") This read facade composes identities, terms and presentation. */
final readonly class ReadHouseAuctions
{
    public function __construct(
        private HouseConfiguration $configuration,
        private FreezeHouseAuctionTerms $terms,
        private HouseBidPolicy $bids,
        private ReadHouseBidHistory $history,
        private HouseSalePolicy $sales,
        private AuthorizeHouseAuctionBuyer $buyers,
        private HouseSaleListingLimit $listingLimit,
        private HouseListingFee $fees,
    ) {}

    /**
     * Public polling reads LAAC only. No balance or source DB probe is exposed to anonymous requests.
     *
     * @return array<string, mixed>
     *
     * @throws QueryException|ModelNotFoundException If the scoped publication is unavailable.
     * @throws InvalidArgumentException If write-mode pricing is misconfigured.
     */
    public function getDetail(int $id, ?User $user, int $historyPage = 1): array
    {
        abort_unless($this->configuration->isEnabled(), 404);
        $house = GameHouse::query()
            ->with('activeAuction')
            ->where($this->configuration->getScope())
            ->whereNull('source_missing_at')
            ->findOrFail($id);
        $characters = $this->getCharacters($user);
        $seller = $characters->firstWhere('external_character_id', $house->owner_id);
        $active = $house->activeAuction;
        $auction = $this->getPublishedAuction($active, $seller, $user);
        $leading = $this->getLeadingHold($auction);
        $write = $this->configuration->getMode() === 'read_write';
        $primaryAvailable = $write && $this->sales->isPrimaryMarketAvailable($house);
        [$terms, $configurationError] = $this->getDisplayTerms($house, $auction, $primaryAvailable && $active === null);
        $minimum = $this->getMinimumBid($terms, $leading);
        $canBid = $write && $minimum !== null
            && $this->isAcceptingBids($house, $active, $characters->first(), $primaryAvailable);
        $canManageSale = $write && $this->canManageSale($house, $seller, $active);

        return [
            'house' => $house,
            'auction' => $auction,
            'listingFeeFailure' => $this->fees->latestFailure($house, $active, $user),
            'leading' => $leading,
            'terms' => $terms,
            'minimum' => $minimum,
            'characters' => $characters,
            'configurationError' => $configurationError,
            'historyAuctionId' => $auction?->id,
            'bidHistory' => $this->history->getPage($user, $auction, $historyPage),
            'canBid' => $canBid,
            'canBuyNow' => $canBid && $this->isBuyNowAvailable($active, $leading),
            'seller' => $seller,
            'canManageSale' => $canManageSale,
            'saleListingAvailableAt' => $this->getListingAvailability($canManageSale ? $seller : null, $house, $active),
            'writeEnabled' => $write,
        ];
    }

    /** Unpublished resale details are visible only to the current seller. */
    private function getPublishedAuction(?HouseAuction $active, ?GameCharacter $seller, ?User $user): ?HouseAuction
    {
        if ($active === null || $active->isVisibleOnMarket()) {
            return $active;
        }

        $ownsListing = $active->listing_fee !== null ? $active->seller_user_id === $user?->id : $seller !== null;

        return $ownsListing ? $active : null;
    }

    /** @throws QueryException|InvalidArgumentException If the available listing quota cannot be determined. */
    private function getListingAvailability(
        ?GameCharacter $seller,
        GameHouse $house,
        ?HouseAuction $active,
    ): ?CarbonImmutable {
        return $seller !== null && $active === null
            ? $this->listingLimit->getAvailableAt($seller->external_account_id, $house->guild_external_id)
            : null;
    }

    /** @throws QueryException If the current reserve cannot be read. */
    private function getLeadingHold(?HouseAuction $auction): ?HouseAuctionHold
    {
        return $auction?->leading_hold_id === null ? null : HouseAuctionHold::query()->find($auction->leading_hold_id);
    }

    private function canManageSale(GameHouse $house, ?GameCharacter $seller, ?HouseAuction $auction): bool
    {
        return $seller !== null && $house->ownership_revision !== null
            && ($auction === null ? $this->sales->canSellHouse($house) : $this->sales->canEdit($house, $auction));
    }

    private function isBuyNowAvailable(?HouseAuction $auction, ?HouseAuctionHold $leading): bool
    {
        return $auction !== null && $this->sales->isBuyNowAvailable($auction, $leading);
    }

    /** @param array<string, int|bool|string>|null $terms */
    private function getMinimumBid(?array $terms, ?HouseAuctionHold $leading): ?int
    {
        if ($terms === null) {
            return null;
        }
        try {
            return $this->bids->calculateMinimumBid(
                (int) $terms['minimumPrice'],
                $leading?->amount,
                (int) $terms['bidIncrement'],
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** @return array{array<string, int|bool|string>|null, bool} */
    private function getDisplayTerms(GameHouse $house, ?HouseAuction $auction, bool $newAuction): array
    {
        if ($newAuction) {
            try {
                return [get_object_vars($this->terms->freeze($house)), false];
            } catch (InvalidArgumentException) {
                return [null, true];
            }
        }

        return [$auction->terms ?? null, false];
    }

    /** @return Collection<int, GameCharacter> */
    private function getCharacters(?User $user): Collection
    {
        $characters = new Collection;
        if ($user?->status === PublicUserStatus::Active && $user->email_verified_at !== null) {
            $account = $user->gameAccountLinks()
                ->where($this->configuration->getScope())
                ->where('status', GameAccountLinkStatus::Active)
                ->value('external_account_id');
            if ($account !== null) {
                $characters = GameCharacter::query()
                    ->where($this->configuration->getScope())
                    ->where('external_account_id', $account)
                    ->whereNull('source_missing_at')
                    ->where('privileged', false)
                    ->where('deletion_pending', false)
                    ->orderBy('name')
                    ->get();
            }
        }

        return $characters;
    }

    /** @throws QueryException If the current selling guild representative cannot be resolved. */
    private function isAcceptingBids(
        GameHouse $house,
        ?HouseAuction $auction,
        ?GameCharacter $bidder,
        bool $primaryAvailable,
    ): bool {
        if ($bidder === null || ($auction !== null && ! $this->isOpen($auction))) {
            return false;
        }
        if ($auction?->market === 'resale') {
            return $this->sales->isCurrentOwnership($house, $auction)
                && $this->buyers->isBuyerAccountDifferent($house, $auction, $bidder);
        }

        return $primaryAvailable;
    }

    private function isOpen(HouseAuction $auction): bool
    {
        return $auction->state === 'open'
            && $auction->pending_command_id === null
            && $auction->ends_at?->timestamp > time();
    }
}
