<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\GameBridge\GameBridgeConnection;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Domain\GameHouse\HouseBidPolicy;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use PDOException;
use SensitiveParameter;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PlaceHouseBid
{
    public function __construct(
        private HouseAuctionAccess $access,
        private HouseConfiguration $configuration,
        private FreezeHouseAuctionTerms $terms,
        private HouseBidPolicy $bids,
        private QueueHouseAuctionCommand $commands,
        private GameBridgeConnection $bridge,
        private ReconcileGameBridgeOperation $reconcile,
        private DatabaseManager $database,
        private AuthorizeHouseAuctionBuyer $buyers,
    ) {}

    /**
     * Reserve one immutable intent under actor/house locks; a queued request is not yet an accepted bid.
     *
     * @param  array{int|null, int}|null  $expectedListing
     *
     * @throws HouseAuctionException|GameBridgeException If eligibility, capacity, amount or availability fails.
     * @throws GameDriverOperationException If the active source profile cannot initialize.
     * @throws InvalidArgumentException If operator terms are invalid.
     * @throws QueryException|JsonException|ModelNotFoundException If locked records cannot be recorded or found.
     * @throws PDOException If the bid transaction cannot begin, commit or roll back.
     * @throws Throwable If bridge resolution, cache, transaction or model hooks fail.
     */
    public function place(
        User $actor,
        int $houseId,
        int $characterId,
        string $amount,
        ?array $expectedListing = null,
    ): GameBridgeOperation {
        $this->access->requireWrites();
        if (! preg_match('/^[1-9][0-9]{0,18}$/D', $amount)
            || filter_var($amount, FILTER_VALIDATE_INT) === false) {
            throw new HouseAuctionException('Enter a positive whole-number gold amount.');
        }

        return $this->submit($actor, $houseId, $characterId, (int) $amount, expectedListing: $expectedListing);
    }

    /** @throws Throwable If authentication, auction state, eligibility or the source envelope cannot be confirmed. */
    public function buyNow(
        User $actor,
        int $houseId,
        int $characterId,
        int $listingRevision,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
        ?int $expectedAuctionId = null,
    ): GameBridgeOperation {
        $this->access->requireWrites();

        $confirmation = [$listingRevision, $password, $code, $expectedAuctionId];

        return $this->submit($actor, $houseId, $characterId, null, $confirmation);
    }

    /**
     * Serialize all buyer mutations on the same active auction, including a purchase at the fixed price.
     *
     * @param  array{int, string, string, int|null}|null  $confirmation
     * @param  array{int|null, int}|null  $expectedListing
     *
     * @throws Throwable If cache, source, authentication or the auction transaction fails.
     */
    private function submit(
        User $actor,
        int $houseId,
        int $characterId,
        ?int $amount,
        #[SensitiveParameter] ?array $confirmation = null,
        ?array $expectedListing = null,
    ): GameBridgeOperation {
        $this->buyers->assertRate($actor);
        $this->bridge->requireOperation('house.release.v1');
        $command = $this->database->connection('app')->transaction(function () use (
            $actor, $houseId, $characterId, $amount, $confirmation, $expectedListing,
        ): GameBridgeOperation {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($actor->id);
            $character = $this->access->getCharacter($user, $characterId);
            GameCharacter::query()
                ->whereKey($character->id)
                ->lockForUpdate()
                ->firstOrFail();
            $house = GameHouse::query()
                ->where($this->configuration->getScope())
                ->lockForUpdate()
                ->findOrFail($houseId);
            $auction = HouseAuction::query()
                ->where('active_house_id', $house->id)
                ->lockForUpdate()
                ->first();
            if ($expectedListing !== null && [$auction?->id, $auction->listing_revision ?? 0] !== $expectedListing) {
                throw new HouseAuctionException('The house auction changed. Check the current terms and try again.');
            }
            if ($auction?->market === 'resale') {
                return $this->submitSale($user, $character, $house, $auction, $amount, $confirmation);
            }
            if ($confirmation !== null || $amount === null) {
                throw new HouseAuctionException('This house is not available for a primary auction.');
            }
            $this->buyers->assertPrimaryAvailable($house);
            $this->bridge->requireOperation('house.reserve.v1');
            $this->bridge->requireOperation('house.purchase.v1');
            $auction ??= HouseAuction::query()->create([
                'house_id' => $house->id,
                'active_house_id' => $house->id,
                'terms' => [
                    ...get_object_vars($this->terms->freeze($house)),
                    'houseKind' => $house->source_type ?? $house->local_type,
                    'houseSize' => $house->size,
                    'townId' => $house->town_id,
                ],
            ]);

            return $this->reserve($user, $character, $auction, $amount);
        }, 3);
        $this->reconcile->run($command);

        return $command->refresh();
    }

    /**
     * @param  array{int, string, string, int|null}|null  $confirmation
     *
     * @throws Throwable If source capabilities, ownership, purchase threshold or authorization have changed.
     */
    private function submitSale(
        User $user,
        GameCharacter $character,
        GameHouse $house,
        HouseAuction $auction,
        ?int $amount,
        #[SensitiveParameter] ?array $confirmation,
    ): GameBridgeOperation {
        $this->buyers->assertResale($house, $auction, $character);
        $missingCapability = 'The game server has not enabled player house sales.';
        $this->bridge->requireOperation('house.sale.reserve.v1', $missingCapability);
        $this->bridge->requireOperation('house.sale.settle.v1', $missingCapability);
        $this->assertAccepting($auction);
        if ($confirmation === null && $amount !== null) {
            return $this->reserve($user, $character, $auction, $amount);
        }
        $leading = HouseAuctionHold::query()->find($auction->leading_hold_id);
        $price = $this->buyers->getConfirmedPrice($user, $auction, $leading, $confirmation);
        $this->assertSameBidderCharacter($leading, $character);
        $this->access->assertCapacity($character, $auction);
        $hold = $this->getHold($leading, $character, $user, $auction);

        return $this->commands->queue($auction, $hold, 'buy_now', $price);
    }

    /**
     * A single pending bid serializes source confirmations; same-account character switching cannot self-outbid.
     *
     * @throws HouseAuctionException If a request is in flight, time expired, bid too low or capacity exhausted.
     * @throws QueryException|JsonException If a hold or immutable command cannot be persisted.
     * @throws Throwable If model lifecycle hooks fail.
     */
    private function reserve(
        User $user,
        GameCharacter $character,
        HouseAuction $auction,
        int $amount,
    ): GameBridgeOperation {
        $this->assertAccepting($auction);
        $leading = HouseAuctionHold::query()->find($auction->leading_hold_id);
        $this->assertSameBidderCharacter($leading, $character);
        $minimum = $this->bids->calculateMinimumBid(
            (int) $auction->terms['minimumPrice'],
            $leading?->amount,
            (int) $auction->terms['bidIncrement'],
        );
        if ($amount < $minimum) {
            throw new HouseAuctionException('The bid is below the minimum accepted amount.');
        }
        $this->access->assertCapacity($character, $auction);
        $hold = $this->getHold($leading, $character, $user, $auction);

        return $this->commands->queue($auction, $hold, 'reserve', $amount);
    }

    /** @throws HouseAuctionException If a bidder attempts to replace their own leading character. */
    private function assertSameBidderCharacter(?HouseAuctionHold $leading, GameCharacter $character): void
    {
        if ($leading !== null && $leading->external_account_id === $character->external_account_id
            && $leading->character_id !== $character->id) {
            throw new HouseAuctionException('Use the same character to increase your leading bid.');
        }
    }

    /** @throws QueryException If the bidder's escrow identity cannot be persisted. */
    private function getHold(
        ?HouseAuctionHold $leading, GameCharacter $character, User $user, HouseAuction $auction,
    ): HouseAuctionHold {
        return ($leading?->character_id === $character->id ? $leading : null) ?? HouseAuctionHold::query()->create([
            'auction_id' => $auction->id,
            'user_id' => $user->id,
            'character_id' => $character->id,
            'external_account_id' => $character->external_account_id,
            'external_character_id' => $character->external_character_id,
            'reservation_id' => (string) Str::ulid(),
        ]);
    }

    /** @throws HouseAuctionException If an in-flight or expired auction cannot accept another bid. */
    private function assertAccepting(HouseAuction $auction): void
    {
        $expired = $auction->ends_at !== null && $auction->ends_at->timestamp <= time();
        if ($auction->pending_command_id !== null || ! in_array($auction->state, ['awaiting_bid', 'open'], true)
            || $expired) {
            throw new HouseAuctionException('This auction is closed or a bid is awaiting game confirmation.');
        }
    }
}
