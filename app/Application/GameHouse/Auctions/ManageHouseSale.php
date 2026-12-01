<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Auth\ConfirmPublicUserCredentials;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ManageHouseSale
{
    public function __construct(
        private DatabaseManager $database,
        private HouseAuctionAccess $access,
        private ConfirmPublicUserCredentials $credentials,
        private FreezeHouseAuctionTerms $terms,
        private HouseSalePolicy $policy,
        private AdminPermissionChecker $permissions,
        private PublishHouseSale $publisher,
        private AuthorizeHouseSaleListing $listing,
        private NotifyGuildHouseSaleApprovers $approvalMail,
    ) {}

    /**
     * Create one sale or edit its unbid terms. A guild sale waits for approval of the submitted terms.
     *
     * @param  array{int|null, int}|null  $expectedListing
     * @param  array{mode: string, rate: int, area: int, amount: int}|null  $expectedFee
     *
     * @throws HouseAuctionException If the sale, buyer terms or live owner are unavailable.
     * @throws GameBridgeException If the bridge or a required operation is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws InvalidArgumentException If the source scope or sale mode is invalid.
     * @throws ModelNotFoundException|QueryException If scoped records cannot be read or saved.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If credential validation, bridge, transaction, cache or model hooks fail.
     */
    public function list(
        User $user,
        int $houseId,
        int $characterId,
        string $minimum,
        string $buyNow,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
        ?array $expectedListing = null,
        ?array $expectedFee = null,
    ): HouseAuction {
        [$minimum, $buyNow] = $this->policy->getPrices($minimum, $buyNow);
        $this->publisher->assertMarketAvailable();
        $this->listing->assertAuthenticationRate($user);

        return $this->database->connection('app')->transaction(function () use (
            $user, $houseId, $characterId, $minimum, $buyNow, $password, $code, $expectedListing, $expectedFee,
        ): HouseAuction {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->credentials->assertCurrent($current, $password, $code);
            $character = $this->access->getCharacter($current, $characterId);
            GameCharacter::query()->lockForUpdate()->findOrFail($character->id);
            $house = $this->listing->getLockedHouse($houseId);
            $guild = $this->listing->getSellingGuild($house, $character);
            $auction = $this->getEditableOrNewSale($house, $character, $guild, $expectedListing);
            $fee = $auction->listing_fee;
            if (! $auction->exists) {
                $this->policy->assertHousingChargesSettled($house);
                $fee = $this->publisher->confirmFeeQuote($house, $expectedFee);
            }
            $wasPublished = $auction->published_at !== null;
            $terms = $auction->exists ? [...$auction->terms, 'minimumPrice' => $minimum] : [
                ...get_object_vars($this->terms->freeze($house, $minimum)),
                'houseKind' => $guild === null ? 'house' : 'guild_house',
                'houseSize' => $house->size,
                'townId' => $house->town_id,
            ];
            $auction->fill([
                'terms' => $terms,
                'seller_user_id' => $current->id,
                'seller_character_id' => $character->id,
                'seller_guid' => $character->external_character_id,
                'seller_account_id' => $character->external_account_id,
                'seller_guild_id' => $guild?->external_id,
                'seller_guild_birth' => $guild?->source_created_at,
                'seller_ownership_revision' => $house->ownership_revision,
                'seller_acquisition_operation_id' => $house->acquisition_operation_id,
                'buy_now_price' => $buyNow,
                'listing_revision' => $auction->exists ? $auction->listing_revision + 1 : 1,
                'listing_fee' => $fee,
                'state' => match (true) {
                    $guild !== null => 'awaiting_approval',
                    ! $wasPublished && $fee !== null => 'awaiting_listing_fee',
                    default => 'open',
                },
            ])->save();
            $this->audit($auction, $auction->listing_revision === 1 ? 'listing' : 'edit_listing');
            if ($guild !== null) {
                $this->approvalMail->record($auction, $house->name, $guild->name);
            } elseif (! $wasPublished) {
                $this->publisher->startPersonalSale($auction, $house);
            }

            return $auction;
        }, 3);
    }

    /**
     * Approve current guild terms and record the first public publication in the same transaction.
     *
     * @throws AuthorizationException If the administrator lacks the sale-approval permission.
     * @throws HouseAuctionException If ownership or approval evidence changed, or the optional reason is too long.
     * @throws GameBridgeException If the bridge or a required operation is unavailable.
     * @throws GameDriverOperationException If the active game driver cannot initialize.
     * @throws InvalidArgumentException If the source scope or sale mode is invalid.
     * @throws QueryException|ModelNotFoundException If scoped records cannot be read or saved.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If source resolution, audit, transaction or delivery-intent creation fail.
     */
    public function approve(int $auctionId, int $revision, string $reason = ''): void
    {
        if (! $this->permissions->currentCan(AdminPermissionKey::GameHouseSalesApprove)) {
            throw new AuthorizationException;
        }
        if (mb_strlen($reason) > 1000) {
            throw new HouseAuctionException('The approval reason may not exceed 1000 characters.');
        }
        $reason = trim($reason);
        $this->publisher->assertMarketAvailable();
        $this->database->connection('app')->transaction(function () use ($auctionId, $revision, $reason): void {
            $chosen = HouseAuction::query()->findOrFail($auctionId);
            $house = $this->listing->getLockedHouse($chosen->house_id);
            $auction = HouseAuction::query()->lockForUpdate()->findOrFail($auctionId);
            $this->assertEditable($house, $auction);
            if ($auction->state !== 'awaiting_approval' || $auction->listing_revision !== $revision) {
                throw new HouseAuctionException('The sale terms changed. Review the current terms before approval.');
            }
            $character = GameCharacter::query()->findOrFail($auction->seller_character_id);
            $this->policy->assertHousingChargesSettled($house);
            $guild = $this->listing->getSellingGuild($house, $character);
            if ($guild === null || $guild->source_created_at !== $auction->seller_guild_birth) {
                throw new HouseAuctionException('The guild or its current leader has changed.');
            }
            $this->publisher->publish($auction, $house, $guild);
            $this->audit($auction, 'approve_listing', $this->permissions->currentAdminUser()?->id,
                $reason === '' ? null : $reason);
        }, 3);
    }

    /**
     * Cancel an unbid sale as the current owner after a fresh credential confirmation.
     *
     * @param  array{int|null, int}|null  $expectedListing
     *
     * @throws HouseAuctionException If ownership, bids or source health prevent withdrawal.
     * @throws InvalidArgumentException If the source scope or sale mode is invalid.
     * @throws QueryException|ModelNotFoundException If scoped records cannot be read or saved.
     * @throws JsonEncodingException If the guild activity payload cannot be encoded.
     * @throws Throwable If authentication, cache or the transaction cannot complete.
     */
    public function cancel(
        User $user,
        int $houseId,
        int $characterId,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
        ?array $expectedListing = null,
    ): void {
        $this->access->requireWrites();
        $this->listing->assertAuthenticationRate($user);
        $this->publisher->refreshHouses();
        $this->database->connection('app')->transaction(function () use (
            $user, $houseId, $characterId, $password, $code, $expectedListing,
        ): void {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->credentials->assertCurrent($current, $password, $code);
            $character = $this->access->getCharacter($current, $characterId);
            $house = $this->listing->getLockedHouse($houseId);
            $this->listing->getSellingGuild($house, $character);
            $auction = HouseAuction::query()->where('active_house_id', $houseId)->lockForUpdate()->first();
            $this->assertExpectedListing($auction, $expectedListing);
            if ($auction === null) {
                throw new HouseAuctionException('This sale can no longer be changed by the owner.');
            }
            $this->assertEditable($house, $auction);
            $auction->update(['state' => 'cancelled', 'active_house_id' => null,
                'finished_at' => now(), 'result_code' => 'seller_cancelled']);
            $this->publisher->recordWithdrawal($auction);
            $this->audit($auction, 'cancel_listing');
        }, 3);
    }

    /**
     * Reuse an active editable sale or charge the original seller's quota for a new listing.
     *
     * @param  array{int|null, int}|null  $expectedListing
     *
     * @throws HouseAuctionException|QueryException|InvalidArgumentException If the sale or quota is unavailable.
     */
    private function getEditableOrNewSale(
        GameHouse $house,
        GameCharacter $character,
        ?GameGuild $guild,
        ?array $expectedListing,
    ): HouseAuction {
        $auction = HouseAuction::query()->where('active_house_id', $house->id)->lockForUpdate()->first();
        $this->assertExpectedListing($auction, $expectedListing);
        if ($auction !== null) {
            $this->assertEditable($house, $auction);

            return $auction;
        }
        $this->listing->assertCanCreateListing($character, $guild);

        return new HouseAuction([
            'house_id' => $house->id,
            'active_house_id' => $house->id,
            'market' => 'resale',
            'listing_account_id' => $character->external_account_id,
        ]);
    }

    /**
     * Compare the confirmed listing with the current row under the same lock as the sale mutation.
     *
     * @param  array{int|null, int}|null  $expectedListing
     *
     * @throws HouseAuctionException If the listing or its revision changed after opening the form.
     */
    private function assertExpectedListing(?HouseAuction $auction, ?array $expectedListing): void
    {
        if ($expectedListing !== null && [$auction?->id, $auction->listing_revision ?? 0] !== $expectedListing) {
            throw new HouseAuctionException('The house sale changed. Close this dialog and try again.');
        }
    }

    /** @throws HouseAuctionException If a sale is locked by financial commitments or changed ownership. */
    private function assertEditable(GameHouse $house, HouseAuction $auction): void
    {
        if (! $this->policy->canEdit($house, $auction)) {
            throw new HouseAuctionException('This sale can no longer be changed by the owner.');
        }
    }

    /** @throws QueryException If the sale's immutable action evidence cannot be recorded. */
    private function audit(HouseAuction $auction, string $kind, ?int $admin = null, ?string $reason = null): void
    {
        HouseAuctionAction::query()->create(['auction_id' => $auction->id, 'kind' => $kind, 'admin_id' => $admin,
            'state' => 'applied', 'amount' => $auction->terms['minimumPrice'], 'reason' => $reason]);
    }
}
