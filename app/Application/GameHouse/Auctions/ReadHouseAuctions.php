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
            ->where($this->configuration->getScope())
            ->whereNull('source_missing_at')
            ->findOrFail($id);
        $auction = HouseAuction::query()
            ->where('house_id', $house->id)
            ->latest('id')
            ->first();
        $active = $auction !== null && $auction->active_house_id !== null;
        $leading = $active ? HouseAuctionHold::query()->find($auction->leading_hold_id) : null;
        $write = $this->configuration->getMode() === 'read_write';
        [$terms, $configurationError] = $this->getDisplayTerms($house, $auction, $write && ! $active);
        $minimum = $this->getMinimumBid($terms, $leading);
        $characters = $this->getCharacters($user);

        return [
            'house' => $house,
            'auction' => $auction,
            'leading' => $leading,
            'terms' => $terms,
            'minimum' => $minimum,
            'characters' => $characters,
            'configurationError' => $configurationError,
            'historyAuctionId' => $active ? $auction->id : null,
            'bidHistory' => $this->history->getPage($user, $auction, $historyPage),
            'canBid' => $write && $minimum !== null && $characters->isNotEmpty()
                && $this->isAcceptingBids($house, $active ? $auction : null),
        ];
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
        if ($newAuction && $house->owner_id === null) {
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

    /** Keep forms closed for unconfirmed first bids and settlement; the action repeats these guards under locks. */
    private function isAcceptingBids(GameHouse $house, ?HouseAuction $auction): bool
    {
        if ($house->owner_id !== null || $house->native_bid_end !== 0) {
            return false;
        }

        return $auction === null || ($auction->state === 'open' && $auction->pending_command_id === null
            && $auction->ends_at?->timestamp > time());
    }
}
