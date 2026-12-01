<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameHouse\Auctions\AdvanceHouseAuctions;
use App\Application\GameHouse\Auctions\CancelHouseAuction;
use App\Application\GameHouse\Auctions\DeliverHouseOutbidMail;
use App\Application\GameHouse\Auctions\FreezeHouseAuctionTerms;
use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Application\GameHouse\Auctions\HouseCharacterDeletionGuard;
use App\Application\GameHouse\Auctions\HouseListingFee;
use App\Application\GameHouse\Auctions\ListAccountHouseBids;
use App\Application\GameHouse\Auctions\ManageHouseSale;
use App\Application\GameHouse\Auctions\PlaceHouseBid;
use App\Application\GameHouse\Auctions\RecordHouseSaleNotice;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Application\GameHouse\HouseQueries;
use App\Application\GameHouse\Notifications\GuildHouseSaleApprovalNotification;
use App\Application\GameHouse\Notifications\HouseOutbidNotification;
use App\Application\GameHouse\Rent\QueueHouseDisposition;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Resources\GameBridgeOperations\Pages\ListGameBridgeOperations;
use App\Filament\Resources\GameHouses\Pages\ViewGameHouse;
use App\Filament\Resources\GameHouses\RelationManagers\AuctionActionsRelationManager;
use App\Filament\Resources\GameHouses\RelationManagers\AuctionsRelationManager;
use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use App\Filament\Resources\HouseAuctions\Pages\ListHouseAuctions;
use App\Filament\Resources\HouseAuctions\Pages\ViewHouseAuction;
use App\Filament\Resources\HouseAuctions\RelationManagers\ActionsRelationManager;
use App\Filament\Resources\HouseAuctions\RelationManagers\HoldsRelationManager;
use App\Jobs\GameHouse\SendGuildHouseSaleApprovalMail;
use App\Jobs\GameHouse\SendHouseOutbidMail;
use App\Livewire\Public\GameHouse\AccountHouseBids;
use App\Livewire\Public\GameHouse\AccountHouses;
use App\Livewire\Public\GameHouse\HouseAuctionPanel;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\GuildHouseSaleApprovalMail;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\GameHouse\HouseAuctionHold;
use App\Models\GameHouse\HouseOutbidMail;
use App\Models\GameHouse\HousePossessionCase;
use App\Models\User;
use Database\Seeders\AdminPermissionSeeder;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeHouseDriver;
use Tests\TestCase;

class HouseAuctionsTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBridgeTransport $bridge;

    private FakeHouseDriver $driver;

    private GameHouse $house;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set(['game-driver.driver' => 'house-test', 'game-driver.profile' => 'test',
            'game-bridge.enabled' => true, 'game-houses.mode' => 'read_write',
            'game-houses.auctions.bid_increment' => 100, 'game-houses.outbid_mail_enabled' => true,
            'game-houses.auctions.maximum_per_character' => 1, 'game-houses.auctions.maximum_per_account' => 2]);
        $this->bridge = new FakeGameBridgeTransport;
        $this->bridge->additionalOperations = ['house.reserve.v1', 'house.release.v1', 'house.purchase.v1'];
        $driver = $this->driver = new FakeHouseDriver;
        $driver->bridge = $this->bridge;
        $driver->snapshot = new HouseSnapshotData([['external_id' => '42', 'name' => 'Auction House',
            'town_id' => '99', 'town_name' => 'Town', 'size' => 10, 'beds' => 1, 'rent' => 100,
            'owner_kind' => 'character', 'owner_id' => null, 'representative_id' => null, 'source_type' => null,
            'native_bid' => 0, 'native_bid_end' => 0, 'paid_until' => 0, 'warnings' => 0]]);
        app(GameDriverRegistry::class)->register('house-test', fn () => $driver);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->house = GameHouse::query()->sole();
    }

    public function test_bid_waits_for_source_confirmation_and_records_one_immutable_command(): void
    {
        [$user, $character] = $this->bidder('100');
        $command = $this->bid($user, $character, '10000');
        $this->assertSame('awaiting_bid', HouseAuction::query()->sole()->state);
        $this->assertSame('reserving', HouseAuctionHold::query()->sole()->state);
        $this->assertNull($this->house->refresh()->owner_id);
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->confirm($command);
        $auction = HouseAuction::query()->sole();
        $this->assertSame('open', $auction->state);
        $this->assertSame(10000, HouseAuctionHold::query()->sole()->amount);
        $this->assertNotNull($auction->ends_at);
        $this->assertNull($auction->pending_command_id);
    }

    public function test_listing_uses_one_market_and_buy_now_reuses_the_confirmed_bid(): void
    {
        [$seller, $owner, $original] = $this->sellingHouse();
        [$buyer, $bidder] = $this->bidder('200');
        $sales = app(ManageHouseSale::class);
        $auction = $sales->list($seller, $this->house->id, $owner->id, '10000', '16000', 'password', '');
        $this->assertSame('resale', $auction->market);
        $this->assertDatabaseCount('guild_house_sale_approval_mail', 0);
        $this->assertSame('open', $auction->state);
        $this->assertSame($auction->published_at->timestamp, $auction->started_at->timestamp);
        $this->confirm($this->bid($buyer, $bidder, '12000'));
        $leading = HouseAuctionHold::query()->sole();
        $this->actingAs($buyer);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertSee('Bidder 100')
            ->call('openSaleAction', 'buy')
            ->set('characterId', (string) $bidder->id)
            ->set('confirmed', true)
            ->set('password', 'password')
            ->call('confirmSaleAction')
            ->assertHasNoErrors()
            ->assertSee('Your purchase is awaiting game confirmation.');
        $purchase = GameBridgeOperation::query()->where('operation', 'house.sale.settle.v1')->sole();
        $this->assertSame('house.sale.settle.v1', $purchase->operation);
        $payload = json_decode($purchase->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('12000', $payload['expectedHeld']);
        $this->assertSame('16000', $payload['amount']);
        $this->assertSame($leading->reservation_id, $payload['reservationId']);
        $this->assertSame('1', $payload['buyNow']);

        $this->driver->snapshot = new HouseSnapshotData([
            [...$original, 'owner_id' => '200', 'ownership_revision' => '12', 'acquisition_price' => 16000],
        ]);
        $this->confirm($purchase);
        $panel->call('refreshStatus')->assertSee('Your house purchase is complete.')
            ->assertSee('Bidder 200')->assertSee('Occupied')->assertDontSee('Bidder 100')
            ->assertDontSee('Place bid')->assertDontSee('Buy Now')->assertSee('List house for sale');
        $this->assertSame('settled', $auction->refresh()->state);
        $this->assertSame('captured', $leading->refresh()->state);
        $this->assertSame(16000, $leading->amount);
        $this->assertSame('200', $this->house->refresh()->owner_id);
        $this->assertDatabaseCount('house_sale_mail', 2);
    }

    public function test_private_sale_notifies_the_selling_character_once_after_publication(): void
    {
        [$seller, $character] = $this->sellingHouse();
        $operation = RecordHouseSaleNotice::PERSONAL_PUBLICATION_OPERATION;
        $this->bridge->additionalOperations[] = $operation;
        $sales = app(ManageHouseSale::class);
        $auction = $sales->list($seller, $this->house->id, $character->id, '10000', '', 'password', '');

        $notice = GameBridgeOperation::query()->where('operation', $operation)->sole();
        $this->assertSame($seller->id, $notice->user_id);
        $this->assertSame([
            'houseId' => '42', 'playerId' => '100', 'accountId' => '100', 'ownershipRevision' => '11',
        ], json_decode($notice->payload, true, flags: JSON_THROW_ON_ERROR));
        $this->assertNotNull($auction->published_at);
        $this->assertNull($auction->pending_command_id);
        $this->assertSame(0, $this->bridge->sends);

        $sales->list($seller, $this->house->id, $character->id, '12000', '', 'password', '');
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->bridge->states[$notice->id] = 'applied';
        $this->bridge->resultCodes[$notice->id] = 'attempted';
        app(AdvanceHouseAuctions::class)->run();
        app(AdvanceHouseAuctions::class)->run();
        $this->assertNotNull($notice->refresh()->finalized_at);
        $this->assertSame(1, $this->bridge->sends);
        $this->assertSame('open', $auction->refresh()->state);
    }

    public function test_listing_fee_is_quoted_reserved_and_captured_once_before_publication(): void
    {
        [$seller, $character] = $this->sellingHouse();
        $this->enableListingFee('per_sqm');
        $noticeOperation = RecordHouseSaleNotice::PERSONAL_PUBLICATION_OPERATION;
        $this->bridge->additionalOperations[] = $noticeOperation;
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->actingAs($seller);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->call('openSaleAction', 'list')
            ->assertSee('Listing fee: 250 gold')
            ->assertSee('10 sqm × 25 gold per sqm')
            ->assertSee('The fee comes from the bank of Bidder 100.')
            ->set('minimumPrice', '10000')
            ->set('password', 'password')
            ->set('confirmed', true)
            ->call('confirmSaleAction')
            ->assertHasNoErrors()
            ->assertSee('Listing fee awaiting game confirmation');
        $auction = HouseAuction::query()->sole();
        $this->assertSame(250, $auction->listing_fee['amount']);
        $this->assertNull($auction->published_at);
        $this->assertNull($auction->ends_at);
        $this->assertSame('Occupied', app(HouseQueries::class)->getState($this->house->fresh()));
        [$buyer] = $this->bidder('200');
        $this->actingAs($buyer);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertDontSee('Player house sale')->assertDontSee('Listing fee awaiting game confirmation');

        $reserve = GameBridgeOperation::query()->sole();
        $this->bridge->lostResponse = true;
        app(AdvanceHouseAuctions::class)->run();
        $this->bridge->lostResponse = false;
        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame(1, $this->bridge->sends);
        $this->assertSame('awaiting_listing_fee', $auction->refresh()->state);
        $this->confirmListingFee($reserve, 'held');
        $capture = GameBridgeOperation::query()->findOrFail($auction->refresh()->pending_command_id);
        $this->assertSame($reserve->payload, $capture->payload);
        $this->assertNull($auction->published_at);

        config()->set('game-houses.sales.listing_fee_enabled', false);
        $failPublication = true;
        HouseAuction::updating(static function (HouseAuction $record) use ($auction, &$failPublication): void {
            if ($failPublication && $record->id === $auction->id && $record->isDirty('published_at')) {
                $failPublication = false;
                throw new RuntimeException('Injected interruption after source capture.');
            }
        });
        $this->acknowledgeListingFee($capture, 'captured');
        $this->assertSame('applied', $capture->refresh()->state);
        $this->assertNull($capture->finalized_at);
        $this->assertNull($auction->refresh()->published_at);
        $this->assertSame($capture->id, $auction->pending_command_id);
        $this->assertFalse(GameBridgeOperation::query()->where('operation', $noticeOperation)->exists());
        app(AdvanceHouseAuctions::class)->run();
        $this->assertNotNull($capture->refresh()->finalized_at);
        $notice = GameBridgeOperation::query()->where('operation', $noticeOperation)->sole();
        $this->assertSame($seller->id, $notice->user_id);
        $this->assertSame(3, $this->bridge->sends);
        $this->assertSame('open', $auction->refresh()->state);
        $this->assertNotNull($auction->published_at);
        $this->assertNotNull($auction->ends_at);
        $this->actingAs($seller);
        $panel->call('refreshStatus')->assertSee('Bidding open');
        app(ManageHouseSale::class)->list($seller, $this->house->id, $character->id, '12000', '', 'password', '');
        $auction->update(['ends_at' => now()->subSecond()]);
        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame('expired', $auction->refresh()->state);
        $this->assertSame(250, $auction->listing_fee['amount']);
        $this->assertDatabaseCount('game_bridge_operations', 3);
    }

    public function test_stale_fee_and_missing_capabilities_fail_before_queueing_and_insufficient_gold_is_visible(): void
    {
        [$seller] = $this->sellingHouse();
        $this->enableListingFee('fixed');
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->actingAs($seller);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->call('openSaleAction', 'list')->assertSee('Listing fee: 25 gold')
            ->set('minimumPrice', '10000')->set('confirmed', true)->set('password', 'password');
        config()->set('game-houses.sales.listing_fee_gold', 50);
        $panel->call('confirmSaleAction')->assertHasErrors('sale')->assertSee('The listing fee changed.');
        $this->assertDatabaseCount('house_auctions', 0);

        $this->bridge->unsupportedOperations = [HouseListingFee::OPERATIONS['fee_refund']];
        $panel->call('openSaleAction', 'list')->assertSee('Listing fee: 50 gold')
            ->set('minimumPrice', '10000')->set('confirmed', true)->set('password', 'password')
            ->call('confirmSaleAction')->assertHasErrors('sale')
            ->assertSee('The game server cannot process house listing fees right now.');
        $this->assertDatabaseCount('game_bridge_operations', 0);

        $this->bridge->unsupportedOperations = [];
        $panel->set('password', 'password')->call('confirmSaleAction')->assertHasNoErrors();
        $reserve = GameBridgeOperation::query()->sole();
        $this->bridge->states[$reserve->id] = 'rejected';
        $this->bridge->resultCodes[$reserve->id] = 'insufficient_funds';
        app(AdvanceHouseAuctions::class)->run();
        $panel->call('refreshStatus')->assertSee('Your character has insufficient gold in the bank.')
            ->call('openSaleAction', 'list')->assertSee('Listing fee: 50 gold');
        $auction = HouseAuction::query()->sole();
        $this->assertSame('cancelled', $auction->state);
        $this->assertNull($auction->published_at);
        $this->assertNull($auction->active_house_id);
        $this->assertDatabaseCount('game_bridge_operations', 1);
    }

    #[DataProvider('listingFeeReturnPhases')]
    public function test_losing_ownership_before_publication_returns_fee_once(bool $captured, string $kind): void
    {
        [$seller, $character, $source] = $this->sellingHouse();
        $this->enableListingFee('fixed');
        $fees = app(HouseListingFee::class);
        $auction = app(ManageHouseSale::class)->list(
            $seller, $this->house->id, $character->id, '10000', '', 'password', '', null, $fees->quote($this->house),
        );
        $reserve = GameBridgeOperation::query()->sole();
        if ($captured) {
            $this->confirmListingFee($reserve, 'held');
        }
        $this->driver->snapshot = new HouseSnapshotData([
            [...$source, 'owner_id' => '200', 'ownership_revision' => '12'],
        ]);
        if ($captured) {
            $this->confirmListingFee(
                GameBridgeOperation::query()->findOrFail($auction->refresh()->pending_command_id), 'captured',
            );
        } else {
            $this->confirmListingFee($reserve, 'held');
        }
        $return = GameBridgeOperation::query()->findOrFail($auction->refresh()->pending_command_id);
        $this->assertSame(HouseListingFee::OPERATIONS[$kind], $return->operation);
        $this->assertSame($reserve->payload, $return->payload);
        $this->assertNull($auction->published_at);
        $this->confirmListingFee($return, 'released');
        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame('cancelled', $auction->refresh()->state);
        $this->assertNull($auction->published_at);
        $this->assertNull($auction->active_house_id);
        $this->assertDatabaseCount('game_bridge_operations', $captured ? 3 : 2);
    }

    /** @return iterable<string, array{bool, string}> */
    public static function listingFeeReturnPhases(): iterable
    {
        yield 'held' => [false, 'fee_release'];
        yield 'captured' => [true, 'fee_refund'];
    }

    public function test_house_returned_to_primary_market_does_not_offer_the_old_resale_buy_now(): void
    {
        config()->set('game-houses.auctions.pricing_path', 'resources/game-houses/pricing.example.json');
        [$seller, $owner, $source] = $this->sellingHouse();
        [$buyer, $bidder] = $this->bidder('200');
        $oldSale = app(ManageHouseSale::class)->list(
            $seller, $this->house->id, $owner->id, '10000', '30000', 'password', '',
        );
        $oldSale->update(['state' => 'settled', 'active_house_id' => null]);
        $this->driver->snapshot = new HouseSnapshotData([
            [...$source, 'owner_id' => null, 'ownership_revision' => '12'],
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();

        $this->actingAs($buyer)->get('/houses/'.$this->house->id)->assertOk()
            ->assertSee('House auction')->assertSee('After the first accepted bid')->assertSee('Place bid')
            ->assertDontSee('Player house sale')->assertDontSee('House purchased')->assertDontSee('Buy Now');

        $this->bid($buyer, $bidder, '10000');
        $this->assertSame('primary', HouseAuction::query()->where('active_house_id', $this->house->id)
            ->sole()->market);
        $this->assertSame(30000, $oldSale->refresh()->buy_now_price);
    }

    public function test_owner_cannot_buy_their_sale_and_expiration_preserves_ownership(): void
    {
        [$seller, $owner] = $this->sellingHouse();
        [$buyer] = $this->bidder('200');
        $auction = app(ManageHouseSale::class)->list($seller, $this->house->id, $owner->id,
            '10000', '16000', 'password', '');
        $url = '/houses/'.$this->house->id;
        $this->actingAs($seller);
        Livewire::test(AccountHouses::class)->assertSee('Sale in progress')->assertSee('Manage house');
        $this->get($url)->assertOk()->assertSee('Edit house sale')
            ->assertDontSee('Place bid')->assertDontSee('Buy Now')->assertDontSee('Your bid (gold)');
        $this->actingAs($buyer)->get($url)->assertOk()->assertSeeInOrder(['Place bid', 'Buy Now']);
        try {
            $this->bid($seller, $owner, '15000');
            $this->fail('Seller was able to bid from the selling TFS account.');
        } catch (HouseAuctionException $exception) {
            $this->assertSame('You cannot buy a house from your own game account.', $exception->getMessage());
        }
        $auction->update(['ends_at' => now()->subSecond()]);
        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame('expired', $auction->refresh()->state);
        $this->assertSame('100', $this->house->refresh()->owner_id);
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->actingAs($seller);
        Livewire::test(AccountHouses::class)->assertDontSee('Sale in progress');
    }

    public function test_premium_protection_blocks_new_listing_without_cancelling_an_active_sale(): void
    {
        [$seller, $owner] = $this->sellingHouse();
        $auction = app(ManageHouseSale::class)->list(
            $seller, $this->house->id, $owner->id, '10000', '16000', 'password', '',
        );
        $case = HousePossessionCase::query()->create([
            'house_id' => $this->house->id,
            'ownership_key' => 'character:100:'.$this->house->refresh()->ownership_revision,
            'reason' => 'premium',
            'event_at' => time() - 1,
            'protected_until' => time() + 60,
            'state' => 'protected',
        ]);

        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame('open', $auction->refresh()->state);
        $this->assertSame($this->house->id, $auction->active_house_id);

        $case->update(['protected_until' => time() - 1]);
        $this->assertNull(app(QueueHouseDisposition::class)->queue($this->house, $case, $owner, $seller->id));
        $this->assertSame('open', $auction->refresh()->state);
        $this->assertDatabaseCount('game_bridge_operations', 0);

        $auction->update(['state' => 'cancelled', 'active_house_id' => null]);
        $this->actingAs($seller)->get('/houses/'.$this->house->id)
            ->assertOk()->assertDontSee('List house for sale');
    }

    public function test_buyer_forms_cannot_reserve_funds_for_a_replacement_listing(): void
    {
        [$seller, $owner] = $this->sellingHouse();
        [$buyer, $bidder] = $this->bidder('200');
        $auction = app(ManageHouseSale::class)->list($seller, $this->house->id, $owner->id,
            '10000', '16000', 'password', '');
        $this->actingAs($buyer);
        $args = ['houseId' => $this->house->id];
        $bid = Livewire::test(HouseAuctionPanel::class, $args)
            ->assertSeeHtml('wire:submit="submit('.$auction->id.', '.$auction->listing_revision.')"')
            ->set('characterId', (string) $bidder->id)->set('amount', '14000');
        $buy = Livewire::test(HouseAuctionPanel::class, $args)->call('openSaleAction', 'buy')
            ->set('characterId', (string) $bidder->id)->set('confirmed', true)->set('password', 'password');

        $replacement = $auction->replicate()->fill(['buy_now_price' => 20000]);
        $auction->update(['active_house_id' => null, 'state' => 'cancelled']);
        $replacement->save();

        $bid->call('submit', $auction->id, $auction->listing_revision)->assertHasErrors('bid')
            ->assertSee('The house auction changed. Check the current terms and try again.');
        $buy->call('confirmSaleAction')->assertHasErrors('sale')
            ->assertSee('Buy Now is unavailable or the sale terms changed.');
        $this->assertNull($replacement->refresh()->pending_command_id);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_seller_forms_cannot_change_a_replacement_listing_and_hide_actions_after_expiry(): void
    {
        [$seller, $owner] = $this->sellingHouse();
        $auction = app(ManageHouseSale::class)->list($seller, $this->house->id, $owner->id,
            '10000', '16000', 'password', '');
        $this->actingAs($seller);
        $args = ['houseId' => $this->house->id];
        $edit = Livewire::test(HouseAuctionPanel::class, $args)->call('openSaleAction', 'list')
            ->set('minimumPrice', '11000')->set('confirmed', true)->set('password', 'password');
        $cancel = Livewire::test(HouseAuctionPanel::class, $args)->call('openSaleAction', 'cancel')
            ->set('confirmed', true)->set('password', 'password');

        $replacement = $auction->replicate()->fill(['buy_now_price' => 20000]);
        $auction->update(['active_house_id' => null, 'state' => 'cancelled']);
        $replacement->save();

        $message = 'The house sale changed. Close this dialog and try again.';
        $edit->call('confirmSaleAction')->assertHasErrors('sale')->assertSee($message);
        $cancel->call('confirmSaleAction')->assertHasErrors('sale')->assertSee($message);
        $this->assertSame('open', $replacement->refresh()->state);
        $this->assertSame(20000, $replacement->buy_now_price);
        $this->assertSame(10000, $replacement->terms['minimumPrice']);

        $replacement->update(['ends_at' => now()->subSecond()]);
        $this->get('/houses/'.$this->house->id)->assertOk()
            ->assertDontSee('Edit house sale')->assertDontSee('Cancel house sale');
    }

    public function test_read_mode_blocks_withdrawal_from_an_already_open_sale_dialog(): void
    {
        [$seller, $owner] = $this->sellingHouse();
        $auction = app(ManageHouseSale::class)->list($seller, $this->house->id, $owner->id,
            '10000', '16000', 'password', '');
        $this->actingAs($seller);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->call('openSaleAction', 'cancel')
            ->set('confirmed', true)
            ->set('password', 'password');

        config()->set('game-houses.mode', 'read');

        $panel->call('confirmSaleAction')->assertHasErrors('sale')
            ->assertDontSee('Cancel house sale')->assertDontSee('Edit house sale');
        $this->assertSame('open', $auction->refresh()->state);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_sale_reports_missing_runtime_and_keeps_the_error_visible_after_polling(): void
    {
        [$seller] = $this->sellingHouse();
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->bridge->additionalOperations = ['house.reserve.v1', 'house.release.v1', 'house.purchase.v1'];
        $this->actingAs($seller);
        $this->get('/houses/'.$this->house->id)->assertSeeInOrder(['Back', 'List house for sale']);

        $message = 'The game server has not enabled player house sales.';
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->call('openSaleAction', 'list')
            ->assertSeeHtml('name="buy_now_price" wire:model="buyNowPrice" autocomplete="off"')
            ->assertDontSeeHtml('name="username" autocomplete="username"')
            ->assertSeeHtml('wire:submit="confirmSaleAction" autocomplete="off"')
            ->assertSeeHtml('type="password" wire:model="password" autocomplete="new-password"')
            ->set('minimumPrice', '10000')
            ->set('confirmed', true)
            ->set('password', 'password')
            ->call('confirmSaleAction')
            ->assertSet('saleFailure', $message)
            ->assertSee($message)
            ->call('refreshStatus')
            ->assertSee($message);
        $this->assertDatabaseCount('house_auctions', 0);
    }

    public function test_confirmed_bid_at_the_fixed_price_disables_buy_now(): void
    {
        [$seller, $owner] = $this->sellingHouse();
        [$buyer, $bidder] = $this->bidder('200');
        $auction = app(ManageHouseSale::class)->list($seller, $this->house->id, $owner->id,
            '10000', '16000', 'password', '');
        $this->confirm($this->bid($buyer, $bidder, '16000'));

        $this->expectException(HouseAuctionException::class);
        $this->expectExceptionMessage('Buy Now is unavailable');
        app(PlaceHouseBid::class)->buyNow($buyer, $this->house->id, $bidder->id, $auction->listing_revision,
            'password', '');
    }

    public function test_guild_sale_approval_records_notice_for_current_linked_members_once(): void
    {
        $this->seed(AdminPermissionSeeder::class);
        Notification::fake();
        $approver = $this->admin();
        $delegatedApprover = $this->saleReviewAdmin(canApprove: true);
        $revokedApprover = $this->saleReviewAdmin(canApprove: true);
        $viewer = $this->saleReviewAdmin(canApprove: false);
        $this->saleReviewAdmin(canApprove: true, canView: false);
        AdminUser::factory()->disabled()->create()->roles()->attach($approver->roles()->sole());
        [$seller, $owner, $guild] = $this->sellingGuildHouse();
        $this->bidder('200');
        [$successor] = $this->bidder('300');
        HouseAuction::query()->create([
            'house_id' => $this->house->id,
            'market' => 'resale',
            'state' => 'cancelled',
            'terms' => [],
            'listing_account_id' => $owner->external_account_id,
            'seller_account_id' => $owner->external_account_id,
            'seller_guild_id' => $guild->external_id,
            'created_at' => now()->subHours(2),
            'published_at' => now()->subMinute(),
        ]);
        $sales = app(ManageHouseSale::class);
        $auction = $sales->list($seller, $this->house->id, $owner->id, '10000', '16000', 'password', '');
        $this->assertSame('awaiting_approval', $auction->state);
        $this->assertNull($auction->published_at);
        $this->assertDatabaseCount('house_sale_mail', 0);
        $this->assertGuildSaleApprovalMail($auction, $approver, $delegatedApprover, $revokedApprover);
        $this->actingAs($viewer, 'admin');
        Livewire::test(ViewGameHouse::class, ['record' => $this->house->id])
            ->assertActionHidden('approveHouseSale')->assertActionHidden('cancelAuction');
        $this->actingAs($approver, 'admin');
        Livewire::test(ListHouseAuctions::class)
            ->assertActionVisible(TestAction::make('approveHouseSale')->table($auction));
        Livewire::test(ViewGameHouse::class, ['record' => $this->house->id])
            ->callAction('approveHouseSale', arguments: ['auctionId' => $auction->id])
            ->assertHasNoActionErrors()
            ->assertActionHidden('approveHouseSale');
        $this->assertSame('open', $auction->refresh()->state);
        $this->assertDatabaseHas('house_auction_actions', [
            'auction_id' => $auction->id,
            'kind' => 'approve_listing',
            'admin_id' => $approver->id,
            'reason' => null,
        ]);
        $this->assertSame($guild->external_id, $auction->seller_guild_id);
        $this->assertDatabaseCount('house_sale_mail', 2);
        $this->assertDatabaseCount('guild_activity_outbox', 1);
        $this->get('/houses/'.$this->house->id)->assertOk()->assertSeeInOrder(['Test Guild', 'Leader', 'Bidder 100'])
            ->assertSee(public_route('characters.show', ['characterName' => 'Bidder 100']));
        $house = $this->house->refresh();
        $house->update(['owner_id' => '300', 'representative_id' => '300', 'ownership_revision' => '12']);
        $guild->update(['leader_id' => '300']);
        $this->actingAs($successor, 'web')->get('/houses/'.$house->id)->assertOk()
            ->assertSee('Player house sale')->assertDontSee('Place bid')->assertDontSee('Buy Now')
            ->assertSee(public_route('characters.show', ['characterName' => 'Bidder 300']))
            ->assertDontSee('Bidder 100');
        app(CancelHouseAuction::class)->cancel($auction->id, 'Cancel published guild sale');
        $this->assertDatabaseHas('guild_activity_outbox', [
            'event_key' => $guild->id.':house_sale_cancelled:'.$auction->id,
        ]);
    }

    public function test_guild_sale_approval_mail_can_be_disabled_at_submission_and_delivery(): void
    {
        Notification::fake();
        $this->admin();
        [$seller, $owner] = $this->sellingGuildHouse();
        $sales = app(ManageHouseSale::class);
        $setting = 'game-houses.sales.guild_approval_mail_enabled';

        config()->set($setting, false);
        $auction = $sales->list($seller, $this->house->id, $owner->id, '10000', '16000', 'password', '');
        $this->assertSame('awaiting_approval', $auction->state);
        $this->assertDatabaseCount('guild_house_sale_approval_mail', 0);

        config()->set($setting, true);
        $revision = $sales->list($seller, $this->house->id, $owner->id, '11000', '16000', 'password', '');
        $mail = GuildHouseSaleApprovalMail::query()->sole();
        $job = new SendGuildHouseSaleApprovalMail($mail->id);
        $this->assertSame($revision->listing_revision, $mail->listing_revision);

        config()->set($setting, false);
        app()->call([$job, 'handle']);
        $this->assertNotNull($mail->refresh()->discarded_at);
        $this->assertNull($mail->sent_at);
        Livewire::test(ViewHouseAuction::class, ['record' => $revision->id])
            ->callAction('approveHouseSale', ['reason' => 'Confirmed sale terms'])
            ->assertHasNoActionErrors();
        $this->assertSame('open', $revision->refresh()->state);
        $this->assertDatabaseHas('house_auction_actions', [
            'auction_id' => $revision->id,
            'kind' => 'approve_listing',
            'reason' => 'Confirmed sale terms',
        ]);
        $this->assertDatabaseCount('house_sale_mail', 1);
        $this->assertDatabaseCount('guild_activity_outbox', 1);
        Notification::assertNothingSent();
    }

    #[DataProvider('listingLimitSubjects')]
    public function test_recent_submission_blocks_another_listing_until_the_slot_reopens(string $subject): void
    {
        $this->freezeSecond();
        [$seller, $owner, $guild] = $this->sellingGuildHouse();
        $sales = app(ManageHouseSale::class);
        HouseAuction::query()->create([
            'house_id' => $this->house->id,
            'market' => 'resale',
            'state' => 'cancelled',
            'terms' => get_object_vars(app(FreezeHouseAuctionTerms::class)->freeze($this->house, 10000)),
            'listing_account_id' => $subject === 'account' ? $owner->external_account_id : '200',
            'seller_guild_id' => $subject === 'guild' ? $guild->external_id : null,
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->actingAs($seller);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertSee('Listing limit reached. You can list another house at '.now()->addHour()->format(
                'Y-m-d H:i:s',
            ).' (UTC).')
            ->assertSeeHtml('aria-describedby="house-sale-listing-limit"')
            ->assertSeeHtml('id="house-sale-listing-limit" role="tooltip" x-cloak x-show="showLimit"')
            ->call('openSaleAction', 'list')
            ->assertSet('saleDialog', null);

        try {
            $sales->list($seller, $this->house->id, $owner->id, '10000', '16000', 'password', '');
            $this->fail('A direct request bypassed the listing limit.');
        } catch (HouseAuctionException $exception) {
            $this->assertSame('The house sale publication limit has been reached. Try again later.',
                $exception->getMessage());
        }
        $this->assertDatabaseCount('house_auctions', 1);
        $this->assertDatabaseCount('guild_house_sale_approval_mail', 0);

        $this->travel(1)->hour();
        $panel->call('refreshStatus')->assertDontSeeHtml('id="house-sale-listing-limit"');
        $auction = $sales->list($seller, $this->house->id, $owner->id, '10000', '16000', 'password', '');
        $this->assertSame('awaiting_approval', $auction->state);
        $this->assertSame($owner->external_account_id, $auction->listing_account_id);
        $this->travelBack();
    }

    /** @return array<string, array{string}> */
    public static function listingLimitSubjects(): array
    {
        return ['game account' => ['account'], 'guild after leadership transfer' => ['guild']];
    }

    public function test_outbid_refund_and_purchase_remain_recoverable_after_public_writes_are_disabled(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($second, $secondCharacter, '10100'));
        $this->assertSame('refund_pending', HouseAuctionHold::query()->oldest('id')->firstOrFail()->state);
        config()->set(['game-houses.enabled' => false, 'game-houses.mode' => 'read']);
        app(AdvanceHouseAuctions::class)->run();
        $release = GameBridgeOperation::query()->where('operation', 'house.release.v1')->sole();
        app(AdvanceHouseAuctions::class)->run();
        $this->confirm($release);
        $auction = HouseAuction::query()->sole();
        $auction->update(['ends_at' => now()->subSecond()]);
        app(AdvanceHouseAuctions::class)->run();
        $purchase = GameBridgeOperation::query()->where('operation', 'house.purchase.v1')->sole();
        $this->assertNull($this->house->refresh()->owner_id);
        $this->confirm($purchase);
        $this->assertSame($secondCharacter->external_character_id, $this->house->refresh()->owner_id);
        $this->assertSame(10100, $this->house->acquisition_price);
        $this->assertSame('settled', $auction->refresh()->state);
        $this->assertNull($auction->active_house_id);
        $this->assertDatabaseCount('house_auction_actions', 4);
    }

    public function test_historical_purchase_confirmation_never_restores_the_purchaser_as_current_owner(): void
    {
        $original = [...$this->driver->snapshot->houses[0], 'ownership_revision' => '11'];
        $this->driver->snapshot = new HouseSnapshotData([$original]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        [$user, $buyer] = $this->bidder('100');
        $this->confirm($this->bid($user, $buyer, '10000'));
        $auction = HouseAuction::query()->sole();
        $auction->update(['ends_at' => now()->subSecond()]);
        app(AdvanceHouseAuctions::class)->run();
        $purchase = GameBridgeOperation::query()->where('operation', 'house.purchase.v1')->sole();

        $this->driver->snapshot = new HouseSnapshotData([
            [...$original, 'owner_id' => '99', 'ownership_revision' => '13', 'acquisition_price' => null],
        ]);
        $this->confirm($purchase);

        $this->assertSame('settled', $auction->refresh()->state);
        $this->assertSame('captured', HouseAuctionHold::query()->sole()->state);
        $this->assertSame('99', $this->house->refresh()->owner_id);
        $this->assertSame('13', $this->house->ownership_revision);
        $this->assertNull($this->house->acquisition_price);
    }

    public function test_rebid_explains_pending_refund_and_becomes_available_after_confirmation(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($second, $secondCharacter, '10100'));
        $this->actingAs($first);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->set('characterId', (string) $firstCharacter->id)->set('amount', '10200')->call('submit')
            ->assertHasErrors('bid')
            ->assertSee('Please wait for your previous bid to be refunded before bidding again.')
            ->assertDontSee('The house ownership or active-bid limit has been reached.');
        $this->assertDatabaseCount('house_auction_holds', 2);
        $this->assertDatabaseCount('game_bridge_operations', 2);
        app(AdvanceHouseAuctions::class)->run();
        $this->confirm(GameBridgeOperation::query()->where('operation', 'house.release.v1')->sole());
        $this->confirm($this->bid($first, $firstCharacter, '10200'));
        $leading = HouseAuctionHold::query()->where('state', 'leading')->sole();
        $this->assertSame($firstCharacter->id, $leading->character_id);
    }

    public function test_pending_refund_does_not_block_rebid_with_spare_capacity(): void
    {
        config()->set('game-houses.auctions.maximum_per_character', 2);
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($second, $secondCharacter, '10100'));
        $this->confirm($this->bid($first, $firstCharacter, '10200'));
        $this->assertSame(2, HouseAuctionHold::query()->where('state', 'refund_pending')->count());
    }

    public function test_own_bid_reuses_reservation_and_rejection_preserves_the_leading_bid(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $firstId = HouseAuctionHold::query()->sole()->reservation_id;
        $increase = $this->bid($user, $character, '10100');
        $this->assertDatabaseCount('house_auction_holds', 1);
        $this->assertSame($firstId, json_decode($increase->payload, true)['reservationId']);
        $this->bridge->states[$increase->id] = 'rejected';
        app(ReconcileGameBridgeOperation::class)->run($increase);
        $this->assertSame(10000, HouseAuctionHold::query()->sole()->amount);
        $this->assertSame('leading', HouseAuctionHold::query()->sole()->state);
        $this->assertNull(HouseAuction::query()->sole()->pending_command_id);
    }

    public function test_unavailable_bridge_never_creates_a_financial_intent(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->bridge->stale = true;
        try {
            $this->bid($user, $character, '10000');
            $this->fail('Stale heartbeat must reject bidding.');
        } catch (GameBridgeException) {
            $this->assertDatabaseCount('house_auction_holds', 0);
            $this->assertDatabaseCount('house_auctions', 0);
        }
    }

    public function test_pending_bid_blocks_races_and_character_switching_cannot_self_outbid(): void
    {
        [$user, $character] = $this->bidder('100');
        $first = $this->bid($user, $character, '10000');
        try {
            $this->bid($user, $character, '10100');
            $this->fail('Pending native reservation must serialize bidding.');
        } catch (HouseAuctionException) {
            $this->assertDatabaseCount('game_bridge_operations', 1);
        }
        $this->confirm($first);
        $other = $character->replicate();
        $other->external_character_id = '101';
        $other->name = 'Another Character';
        $other->name_normalized = 'another character';
        $other->save();
        $this->expectException(HouseAuctionException::class);
        $this->bid($user, $other, '10100');
    }

    public function test_missing_financial_evidence_keeps_the_operation_locked_for_verification(): void
    {
        [$user, $character] = $this->bidder('100');
        $command = $this->bid($user, $character, '10000');
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'completed';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertNull($command->refresh()->finalized_at);
        $this->assertSame($command->id, HouseAuction::query()->sole()->pending_command_id);
        $this->assertSame('reserving', HouseAuctionHold::query()->sole()->state);
    }

    public function test_admin_auction_journal_links_to_existing_bridge_listing_and_both_tabs_render(): void
    {
        [$user, $character] = $this->bidder('100');
        $command = $this->bid($user, $character, '10000');
        $this->confirm($command);
        $otherCommand = $this->bid($user, $character, '10100');
        $this->admin();
        $auction = HouseAuction::query()->sole();
        $props = ['ownerRecord' => $auction, 'pageClass' => ViewHouseAuction::class];
        $journal = Livewire::test(ActionsRelationManager::class, $props);
        $journal->assertSuccessful();
        $journal->assertCanSeeTableRecords(HouseAuctionAction::all())
            ->assertSee(GameBridgeOperationResource::getUrl('index', ['search' => $command->id]), false);
        Livewire::test(HoldsRelationManager::class, $props)
            ->assertCanSeeTableRecords(HouseAuctionHold::all())->assertSuccessful();
        $journal->call('$refresh')->assertSuccessful();
        $houseProps = ['ownerRecord' => $auction->house, 'pageClass' => ViewGameHouse::class];
        $houseAuctions = Livewire::test(AuctionsRelationManager::class, $houseProps);
        $houseAuctions->assertSuccessful();
        $houseAuctions->assertCanSeeTableRecords([$auction]);
        $houseJournal = Livewire::test(AuctionActionsRelationManager::class, $houseProps);
        $houseJournal->assertSuccessful();
        $houseJournal->assertCanSeeTableRecords(HouseAuctionAction::all())
            ->assertSee(GameBridgeOperationResource::getUrl('index', ['search' => $command->id]), false);
        Livewire::withQueryParams(['search' => $command->id])->test(ListGameBridgeOperations::class)
            ->assertSet('tableSearch', $command->id)->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$command])->assertCanNotSeeTableRecords([$otherCommand]);
    }

    public function test_admin_copies_full_reservation_and_command_ids_despite_visual_truncation(): void
    {
        [$user, $character] = $this->bidder('100');
        $command = $this->bid($user, $character, '10000');
        $this->admin();
        $auction = HouseAuction::query()->sole();
        $props = ['ownerRecord' => $auction, 'pageClass' => ViewHouseAuction::class];
        $holds = Livewire::test(HoldsRelationManager::class, $props);
        $holds->assertSee('aria-label="Copy identifier"', false)->assertSee('clipboard.writeText(value)', false);
        $hold = HouseAuctionHold::query()->sole();
        $holdsComponent = $holds->instance();
        $this->assertInstanceOf(HoldsRelationManager::class, $holdsComponent);
        $reservation = $holdsComponent->getTable()->getColumn('reservation_id');
        $this->assertInstanceOf(TextColumn::class, $reservation);
        $reservation->record($hold);
        $this->assertSame($hold->reservation_id, $reservation->getCopyableState($hold->reservation_id));
        $this->assertNotSame($hold->reservation_id, $reservation->formatState($hold->reservation_id));
        $journal = Livewire::test(ActionsRelationManager::class, $props);
        $journal->assertSee('aria-label="Copy identifier"', false)->assertSee('clipboard.writeText(value)', false);
        $journalComponent = $journal->instance();
        $this->assertInstanceOf(ActionsRelationManager::class, $journalComponent);
        $bridge = $journalComponent->getTable()->getColumn('bridge_operation_id');
        $this->assertInstanceOf(TextColumn::class, $bridge);
        $bridge->record(HouseAuctionAction::query()->sole());
        $this->assertSame($command->id, $bridge->getCopyableState($command->id));
        $this->assertNotSame($command->id, $bridge->formatState($command->id));
    }

    public function test_admin_house_detail_shows_release_guidance_for_a_market_hold(): void
    {
        $this->admin();
        Livewire::test(ViewGameHouse::class, ['record' => $this->house->id])->assertDontSee('Market hold review');
        $this->house->update(['market_held' => true, 'owner_id' => '100']);
        Livewire::test(ViewGameHouse::class, ['record' => $this->house->id])
            ->assertSee('Market hold review')->assertSee('laac_release_house_market_hold')
            ->assertSee('engine_house_market_holds');
    }

    public function test_administrative_cancellation_is_audited_and_refunds_only_after_source_confirmation(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $this->admin();
        $auction = HouseAuction::query()->sole();
        $list = Livewire::test(ListHouseAuctions::class)->assertCanSeeTableRecords([$auction])
            ->assertActionVisible(TestAction::make('view')->table($auction))
            ->assertActionVisible(TestAction::make('cancelAuction')->table($auction));
        $listComponent = $list->instance();
        $this->assertInstanceOf(ListHouseAuctions::class, $listComponent);
        $this->assertInstanceOf(ActionGroup::class, $listComponent->getTable()->getRecordActions()[0]);
        $this->get(HouseAuctionResource::getUrl('view', ['record' => $auction->id]))->assertOk();
        $housePage = Livewire::test(ViewGameHouse::class, ['record' => $this->house->id]);
        $housePage->callAction('cancelAuction', ['reason' => 'Old confirmation'], ['auctionId' => $auction->id + 1]);
        $this->assertSame('open', $auction->refresh()->state);
        $housePage->callAction('cancelAuction', ['reason' => 'Map maintenance'], ['auctionId' => $auction->id])
            ->assertHasNoActionErrors()
            ->assertActionHidden('cancelAuction');
        $this->assertSame('refunding', $auction->refresh()->state);
        $this->assertDatabaseHas('house_auction_actions', ['kind' => 'cancel', 'reason' => 'Map maintenance']);
        app(AdvanceHouseAuctions::class)->run();
        $this->confirm(GameBridgeOperation::query()->where('operation', 'house.release.v1')->sole());
        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame('cancelled', $auction->refresh()->state);
        $this->assertNull($auction->active_house_id);
    }

    public function test_admin_cannot_cancel_an_unknown_source_effect_and_deletion_cannot_destroy_its_recipient(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->bid($user, $character, '10000');
        $this->admin();
        try {
            app(CancelHouseAuction::class)->cancel(HouseAuction::query()->sole()->id, 'Must not invent a refund');
            $this->fail('An unresolved source command must remain locked.');
        } catch (HouseAuctionException) {
            $this->assertDatabaseCount('house_auction_actions', 1);
        }
        $this->expectException(ValidationException::class);
        app(HouseCharacterDeletionGuard::class)->assertAvailable($character);
    }

    public function test_losing_portal_eligibility_at_deadline_refunds_instead_of_purchasing(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        HouseAuction::query()->sole()->update(['ends_at' => now()->subSecond()]);
        $user->update(['status' => PublicUserStatus::Banned]);
        app(AdvanceHouseAuctions::class)->run();
        $this->assertSame('refunding', HouseAuction::query()->sole()->state);
        $this->assertFalse(GameBridgeOperation::query()->where('operation', 'house.purchase.v1')->exists());
        app(AdvanceHouseAuctions::class)->run();
        $this->assertTrue(GameBridgeOperation::query()->where('operation', 'house.release.v1')->exists());
    }

    public function test_capacity_is_reserved_by_leading_bids_and_unknown_money_keeps_its_slot(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $other = $this->house->replicate();
        $other->external_id = '43';
        $other->name = 'Second home';
        $other->save();
        $this->expectException(HouseAuctionException::class);
        app(PlaceHouseBid::class)->place($user, $other->id, $character->id, '10000');
    }

    public function test_write_price_ordering_uses_town_json_not_area_alone(): void
    {
        $this->house->update(['town_id' => '1', 'size' => 10]);
        $other = $this->house->replicate();
        $other->external_id = '43';
        $other->town_id = '99';
        $other->size = 12;
        $other->save();
        $query = app(HouseQueries::class);
        $this->assertSame([$other->id, $this->house->id],
            $query->getPage('', '', '', '', 'price_asc', 25, 1)->pluck('id')->all());
        $this->assertSame([$this->house->id, $other->id],
            $query->getPage('', '', '', '', 'price_desc', 25, 1)->pluck('id')->all());
    }

    public function test_active_auction_status_and_filter_are_not_overwritten_by_a_free_source_snapshot(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $this->artisan('game:sync:houses')->assertSuccessful();
        $query = app(HouseQueries::class);
        $this->assertSame(0, $query->getPage('', '', '', 'free', 'name', 25, 1)->total());
        $this->assertSame(1, $query->getPage('', '', '', 'auction', 'name', 25, 1)->total());
        $this->assertSame('Open auction', $query->getState($query->getCurrentQuery()->sole()));
    }

    public function test_public_write_form_and_configuration_failure_are_safe_and_scoped(): void
    {
        [$user] = $this->bidder('100');
        $this->actingAs($user)->get('/houses/'.$this->house->id)->assertOk()->assertSee('Place bid');
        config()->set('game-houses.auctions.pricing_path', '/missing-house-auction-prices.json');
        $this->get('/houses/'.$this->house->id)->assertOk()->assertDontSee('Place bid')
            ->assertSee('House bidding is temporarily unavailable. Please contact support.');
        config()->set('game-houses.mode', 'read');
        $this->get('/houses/'.$this->house->id)->assertOk()->assertDontSee('Place bid');
    }

    public function test_rejected_bid_polling_keeps_the_form_and_scopes_button_loading_to_submission(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->actingAs($user);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->set('characterId', (string) $character->id)->set('amount', '10000')->call('submit');
        $command = GameBridgeOperation::query()->sole();
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'insufficient_funds';
        $panel->call('refreshStatus')->assertSet('commandId', null)
            ->assertSee('Your character has insufficient gold in the bank.')
            ->assertSee('Place bid')->assertSee('wire:target="submit"', false)
            ->assertSee('wire:poll.5s="refreshStatus"', false)
            ->call('refreshStatus')->call('refreshStatus')
            ->assertSet('characterId', (string) $character->id)->assertSet('amount', '10000')
            ->assertSee('Your character has insufficient gold in the bank.')
            ->assertSee('Place bid')->assertSee('wire:target="submit"', false);
    }

    public function test_unissued_refunds_survive_settlement_and_changed_source_house_metadata(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($second, $secondCharacter, '10100'));
        $auction = HouseAuction::query()->sole();
        $auction->update(['active_house_id' => null, 'state' => 'settled']);
        $this->house->update(['owner_id' => $secondCharacter->external_character_id, 'size' => 0]);
        app(AdvanceHouseAuctions::class)->run();
        $release = GameBridgeOperation::query()->where('operation', 'house.release.v1')->sole();
        $this->assertSame('10', json_decode($release->payload, true)['houseSize']);
        $this->confirm($release);
        $this->assertSame('released', HouseAuctionHold::query()->oldest('id')->firstOrFail()->state);
    }

    public function test_bid_history_shows_requested_amount_and_premium_refusal_without_inventing_escrow(): void
    {
        [$user, $character] = $this->bidder('100');
        $command = $this->bid($user, $character, '10000');
        $this->actingAs($user);
        Livewire::test(AccountHouseBids::class)->assertSee('Bid amount')->assertSee('10,000 gold')
            ->assertSee('Awaiting bank confirmation');
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'premium_required';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $hold = HouseAuctionHold::query()->sole();
        $this->assertSame(0, $hold->amount);
        HouseAuctionAction::query()->create(['auction_id' => $hold->auction_id, 'hold_id' => $hold->id,
            'kind' => 'cancel', 'amount' => 0, 'state' => 'applied']);
        Livewire::test(AccountHouseBids::class)->assertSee('Bid amount')->assertSee('10,000 gold')
            ->assertSee('Bid declined')->assertSee('Your character needs premium to bid on this house.')
            ->assertSee('No funds were reserved.')->assertDontSee('>0 gold', false);
        $this->actingAs(User::factory()->create());
        Livewire::test(AccountHouseBids::class)->assertDontSee('Auction House')->assertDontSee('10,000 gold');
    }

    public function test_failed_increase_history_preserves_confirmed_amount_and_explains_latest_refusal(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $command = $this->bid($user, $character, '10100');
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'insufficient_funds';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->actingAs($user);
        Livewire::test(AccountHouseBids::class)->assertSee('Confirmed bid')->assertSee('10,000 gold')
            ->assertSee('Leading bid')->assertSee('Last bid declined')->assertSee('10,100 gold')
            ->assertSee('Your character has insufficient gold in the bank.')
            ->assertDontSee('No funds were reserved.');
    }

    public function test_confirmed_outbid_records_one_mail_and_distinguishes_refund_status(): void
    {
        Notification::fake();
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $command = $this->bid($second, $secondCharacter, '10100');
        $this->assertDatabaseCount('house_outbid_mail_outbox', 0);
        $this->confirm($command);
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertDatabaseCount('house_outbid_mail_outbox', 1);
        Notification::assertNothingSent();
        $this->actingAs($first);
        Livewire::test(AccountHouseBids::class)->assertSee('Your bid was outbid.')
            ->assertSee('Refund awaiting game confirmation')->assertDontSee('Refund confirmed');
        Queue::fake();
        $this->artisan('game:houses:dispatch-outbid-mail')->assertSuccessful();
        Queue::assertPushed(SendHouseOutbidMail::class);
        $mail = HouseOutbidMail::query()->sole();
        $delivery = app(DeliverHouseOutbidMail::class);
        $delivery->deliver($mail->id);
        $delivery->deliver($mail->id);
        Notification::assertSentToTimes($first, HouseOutbidNotification::class, 1);
        Notification::assertNotSentTo($second, HouseOutbidNotification::class);
        Notification::assertSentTo($first, HouseOutbidNotification::class,
            function (HouseOutbidNotification $notification) use ($first): bool {
                $message = $notification->toMail($first);
                $text = implode(' ', $message->introLines);
                $this->assertStringContainsString('Auction House', $text);
                $this->assertStringContainsString('Bidder 100', $text);
                $this->assertStringContainsString('10,000', $text);
                $this->assertStringContainsString('10,100', $text);
                $this->assertStringNotContainsString('Bidder 200', $text);
                $this->assertSame(route('account.dashboard', ['section' => 'my-house-bids']).'#my-house-bids',
                    $message->actionUrl);

                return true;
            });
        app(AdvanceHouseAuctions::class)->run();
        $this->confirm(GameBridgeOperation::query()->where('operation', 'house.release.v1')->sole());
        Livewire::test(AccountHouseBids::class)->assertSee('Your bid was outbid.')->assertSee('Refund confirmed');
    }

    public function test_no_outbid_mail_for_failed_higher_bid_self_increase_or_disabled_notifications(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $failed = $this->bid($second, $secondCharacter, '10100');
        $this->bridge->states[$failed->id] = 'rejected';
        $this->bridge->resultCodes[$failed->id] = 'insufficient_funds';
        app(ReconcileGameBridgeOperation::class)->run($failed);
        $this->assertDatabaseCount('house_outbid_mail_outbox', 0);
        $this->confirm($this->bid($first, $firstCharacter, '10100'));
        $this->assertDatabaseCount('house_outbid_mail_outbox', 0);
        config()->set('game-houses.outbid_mail_enabled', false);
        $this->confirm($this->bid($second, $secondCharacter, '10200'));
        $this->assertDatabaseCount('house_outbid_mail_outbox', 0);
        $this->actingAs($first);
        Livewire::test(AccountHouseBids::class)->assertSee('Your bid was outbid.');
    }

    #[DataProvider('invalidOutbidRecipients')]
    public function test_outbid_delivery_discards_changed_recipient_or_disabled_mail(string $change): void
    {
        Notification::fake();
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($second, $secondCharacter, '10100'));
        if ($change === 'email') {
            $first->update(['email' => 'changed@example.test']);
        } elseif ($change === 'link') {
            $first->gameAccountLinks()->update(['external_account_id' => '999']);
        } elseif ($change === 'character') {
            $firstCharacter->update(['external_account_id' => '999']);
        } else {
            config()->set('game-houses.outbid_mail_enabled', false);
        }
        $mail = HouseOutbidMail::query()->sole();
        app(DeliverHouseOutbidMail::class)->deliver($mail->id);
        $this->assertNotNull($mail->refresh()->discarded_at);
        Notification::assertNothingSent();
    }

    /** @return list<array{string}> */
    public static function invalidOutbidRecipients(): array
    {
        return [['email'], ['link'], ['character'], ['disabled']];
    }

    public function test_delivery_failure_keeps_outbox_retryable_without_repeating_financial_actions(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($second, $secondCharacter, '10100'));
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail transport unavailable'));
        $mail = HouseOutbidMail::query()->sole();
        try {
            app(DeliverHouseOutbidMail::class)->deliver($mail->id);
            $this->fail('Delivery failure must propagate to the queue.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Mail transport unavailable', $exception->getMessage());
        }
        $this->assertNull($mail->refresh()->sent_at);
        $this->assertDatabaseCount('house_auction_actions', 2);
        Notification::fake();
        app(DeliverHouseOutbidMail::class)->deliver($mail->id);
        Notification::assertSentToTimes($first, HouseOutbidNotification::class, 1);
        $this->assertDatabaseCount('house_auction_actions', 2);
    }

    public function test_account_bid_summary_limits_recent_entries_orders_increases_and_displays_utc_dates(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $original = HouseAuctionHold::query()->sole();
        for ($index = 1; $index <= 21; $index++) {
            $hold = $original->replicate();
            $hold->reservation_id = str_pad((string) $index, 26, '0', STR_PAD_LEFT);
            $hold->save();
            HouseAuctionAction::query()->create(['auction_id' => $hold->auction_id, 'hold_id' => $hold->id,
                'kind' => 'reserve', 'amount' => 10000 + $index, 'state' => 'applied']);
        }
        config()->set('game-houses.account_bids_visible_rows', 2);
        $reader = app(ListAccountHouseBids::class);
        $summary = $reader->read($user);
        $this->assertCount(20, $summary['holds']);
        $this->assertSame(2, $summary['visibleBids']);
        $this->assertFalse($summary['holds']->contains('id', $original->id));
        $submittedAt = now()->utc()->subMinutes(5)->startOfMinute();
        HouseAuctionAction::query()->create(['auction_id' => $original->auction_id, 'hold_id' => $original->id,
            'kind' => 'reserve', 'amount' => 20000, 'state' => 'rejected', 'result_code' => 'insufficient_funds',
            'created_at' => $submittedAt, 'updated_at' => $submittedAt]);
        $this->assertSame($original->id, $reader->read($user)['holds']->first()->id);
        $this->assertDatabaseCount('house_auction_holds', 22);
        $this->actingAs($user);
        Livewire::test(AccountHouseBids::class)->assertSee('boundedItemList(2)', false)
            ->assertSee('id="my-house-bids"', false)->assertSee('scroll-mt-24', false)
            ->assertSee('theme-scrollbar', false)->assertSee('overflow-y-auto', false)
            ->assertSee('Bid placed (UTC)')->assertSee('Status updated (UTC)')
            ->assertSee($submittedAt->format('Y-m-d H:i'))->assertDontSee('nextPage(', false)
            ->assertViewHas('holds', fn ($holds) => $holds->count() === 20);
    }

    public function test_house_history_lists_own_submissions_and_increases_with_themed_pagination(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        for ($index = 1; $index <= 6; $index++) {
            $this->confirm($this->bid($user, $character, (string) (10000 + $index * 100)));
        }
        $this->actingAs($user);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id]);
        $panel->assertViewHas('bidHistory', fn ($history) => $history->count() === 5 && $history->total() === 7)
            ->assertSee('My bids in this auction')->assertSee('10,600 gold')->assertSee('Leading bid')
            ->assertSee('Replaced by your higher bid')->assertDontSee('Bid accepted')
            ->assertSee('wire:target="previousPage,nextPage,gotoPage"', false)
            ->assertSee('theme-scrollbar', false)->assertSee("nextPage('houseBidHistoryPage')", false);
        $panel->call('nextPage', 'houseBidHistoryPage')
            ->assertViewHas('bidHistory', fn ($history) => $history->currentPage() === 2 && $history->count() === 2)
            ->assertSee('10,100 gold')->assertSee('10,000 gold')
            ->assertViewHas('bidHistory', fn ($history) => $history->every(
                fn ($attempt) => HouseAuctionLabels::bidAttempt($attempt, HouseAuction::query()->sole())
                    === 'Replaced by your higher bid'));
        $panel->call('refreshStatus')->assertSet('paginators.houseBidHistoryPage', 2);
    }

    public function test_house_history_is_private_and_does_not_follow_a_house_into_its_next_auction(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '12000'));
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertViewHas('bidHistory', null)->assertDontSee('My bids in this auction');
        $this->actingAs($second);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertViewHas('bidHistory', fn ($history) => $history->total() === 0)
            ->assertSee('You have not submitted a bid in this auction.')->assertDontSee('Bidder 100');
        $this->actingAs($first);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id]);
        $panel->call('setPage', 2, 'houseBidHistoryPage');
        HouseAuction::query()->sole()->update(['state' => 'settled', 'active_house_id' => null]);
        $panel->call('refreshStatus')->assertViewHas('bidHistory', null)
            ->assertDontSee('My bids in this auction');
        $this->confirm($this->bid($second, $secondCharacter, '13000'));
        $panel->call('refreshStatus')->assertSet('paginators.houseBidHistoryPage', 1)
            ->assertViewHas('bidHistory', fn ($history) => $history->total() === 0);
    }

    public function test_active_auction_history_distinguishes_rejected_increases_from_accepted_bids(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $command = $this->bid($user, $character, '10100');
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'insufficient_funds';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->actingAs($user);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertViewHas('bidHistory', fn ($history) => $history->total() === 2)
            ->assertSee('10,100 gold')->assertSee('Bid declined')->assertSee('Leading bid')
            ->assertDontSee('Replaced by your higher bid')->assertDontSee('Your bid was outbid.')
            ->assertSee('Your character has insufficient gold in the bank.');
    }

    public function test_history_marks_displaced_bid_outbid_and_earlier_self_increase_superseded(): void
    {
        [$first, $firstCharacter] = $this->bidder('100');
        [$second, $secondCharacter] = $this->bidder('200');
        $this->confirm($this->bid($first, $firstCharacter, '10000'));
        $this->confirm($this->bid($first, $firstCharacter, '10100'));
        $this->confirm($this->bid($second, $secondCharacter, '10200'));
        $auction = HouseAuction::query()->sole();
        $this->actingAs($first);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertSee('Your bid was outbid.')->assertSee('Replaced by your higher bid')
            ->assertDontSee('Bid accepted')
            ->assertViewHas('bidHistory', fn ($history) => $history->map(
                fn ($attempt) => HouseAuctionLabels::bidAttempt($attempt, $auction))->all()
                    === ['Your bid was outbid.', 'Replaced by your higher bid']);
        $this->actingAs($second);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertSee('Leading bid')->assertDontSee('Your bid was outbid.')
            ->assertDontSee('Replaced by your higher bid');
    }

    public function test_pending_increase_does_not_replace_the_confirmed_leading_submission(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->confirm($this->bid($user, $character, '10000'));
        $this->bid($user, $character, '10100');
        $auction = HouseAuction::query()->sole();
        $this->actingAs($user);
        Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id])
            ->assertViewHas('bidHistory', fn ($history) => $history->map(
                fn ($attempt) => HouseAuctionLabels::bidAttempt($attempt, $auction))->all()
                    === ['Awaiting bank confirmation', 'Leading bid'])
            ->assertDontSee('Replaced by your higher bid')->assertDontSee('Your bid was outbid.');
    }

    public function test_feedback_distinguishes_pending_success_and_refusal_without_stale_success_styling(): void
    {
        [$user, $character] = $this->bidder('100');
        $this->actingAs($user);
        $panel = Livewire::test(HouseAuctionPanel::class, ['houseId' => $this->house->id]);
        $panel->set('characterId', (string) $character->id)->set('amount', '10000')->call('submit')
            ->assertSet('feedbackType', 'info')->assertSee('data-feedback-type="info"', false)
            ->assertSee('laac-state-info', false);
        $this->confirm(GameBridgeOperation::query()->sole());
        $panel->call('refreshStatus')->assertSet('feedbackType', 'success')
            ->assertSee('Your bid has been accepted.')->assertSee('data-feedback-type="success"', false)
            ->assertSee('laac-state-success', false);
        $panel->set('amount', '10100')->call('submit')->assertSet('feedbackType', 'info')
            ->assertSee('data-feedback-type="info"', false)->assertDontSee('data-feedback-type="success"', false);
        $command = GameBridgeOperation::query()->latest('id')->firstOrFail();
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'insufficient_funds';
        $panel->call('refreshStatus')->assertSet('feedbackType', 'error')
            ->assertSee('Your character has insufficient gold in the bank.')
            ->assertSee('data-feedback-type="error"', false)->assertSee('laac-state-danger', false);
    }

    public function test_outbid_section_hint_survives_the_guest_login_redirect(): void
    {
        $target = route('account.dashboard', ['section' => 'my-house-bids']);
        $this->get($target)->assertRedirect(public_route('login.show', ['redirect' => $target]));
    }

    private function admin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'super_admin', 'name' => 'Super Admin']);
        $admin->roles()->attach($role);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /** Create an admin with independently assignable house view and sale approval permissions. */
    private function saleReviewAdmin(bool $canApprove, bool $canView = true): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'reviewer-'.$admin->id, 'name' => 'House reviewer']);
        $keys = [AdminPermissionKey::AdminAccess->value];
        if ($canView) {
            $keys[] = AdminPermissionKey::GameHousesView->value;
        }
        if ($canApprove) {
            $keys[] = AdminPermissionKey::GameHouseSalesApprove->value;
        }
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', $keys)->pluck('id'));
        $admin->roles()->attach($role);

        return $admin;
    }

    /** Run the recurring dispatcher and exercise delivery with a permission revoked after submission. */
    private function assertGuildSaleApprovalMail(
        HouseAuction $auction,
        AdminUser $approver,
        AdminUser $delegatedApprover,
        AdminUser $revokedApprover,
    ): void {
        $this->assertDatabaseCount('guild_house_sale_approval_mail', 3);
        $revokedApprover->roles()->detach();
        Queue::fake();
        $this->artisan('game:houses:dispatch-outbid-mail')->assertSuccessful();
        Queue::assertPushed(SendGuildHouseSaleApprovalMail::class, 3);
        foreach (GuildHouseSaleApprovalMail::query()->get() as $mail) {
            $job = new SendGuildHouseSaleApprovalMail($mail->id);
            app()->call([$job, 'handle']);
            app()->call([$job, 'handle']);
        }
        Notification::assertCount(2);
        Notification::assertSentTo($delegatedApprover, GuildHouseSaleApprovalNotification::class);
        Notification::assertNotSentTo($revokedApprover, GuildHouseSaleApprovalNotification::class);
        Notification::assertSentTo($approver, GuildHouseSaleApprovalNotification::class,
            function (GuildHouseSaleApprovalNotification $notification) use ($auction, $approver): bool {
                $message = $notification->toMail($approver);
                $this->assertStringContainsString('Test Guild', implode(' ', $message->introLines));
                $this->assertStringContainsString('Auction House', implode(' ', $message->introLines));
                $this->assertSame(
                    HouseAuctionResource::getUrl('view', ['record' => $auction->id], panel: 'admin'),
                    $message->actionUrl,
                );

                return true;
            });
    }

    /** @return array{User, GameCharacter} */
    private function bidder(string $externalId): array
    {
        $user = User::factory()->create();
        $scope = $this->house->only(['server_key', 'driver_key', 'driver_profile']);
        $user->gameAccountLinks()->create([...$scope, 'external_account_id' => $externalId, 'status' => 'active']);
        $character = GameCharacter::query()->create([...$scope, 'external_account_id' => $externalId,
            'external_character_id' => $externalId, 'name' => 'Bidder '.$externalId,
            'name_normalized' => 'bidder '.$externalId, 'level' => 20, 'experience' => '1000',
            'vocation_key' => '1', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);

        return [$user, $character];
    }

    private function bid(User $user, GameCharacter $character, string $amount): GameBridgeOperation
    {
        return app(PlaceHouseBid::class)->place($user, $this->house->id, $character->id, $amount);
    }

    /** @return array{User, GameCharacter, array<string, int|string|null>} */
    private function sellingHouse(): array
    {
        [$seller, $character] = $this->bidder('100');
        $this->bridge->additionalOperations = [...$this->bridge->additionalOperations,
            'house.sale.reserve.v1', 'house.sale.settle.v1'];
        $row = [...$this->driver->snapshot->houses[0], 'owner_id' => '100', 'ownership_revision' => '11'];
        $this->driver->snapshot = new HouseSnapshotData([$row]);

        return [$seller, $character, $row];
    }

    /** @return array{User, GameCharacter, GameGuild} */
    private function sellingGuildHouse(): array
    {
        [$seller, $owner, $source] = $this->sellingHouse();
        $scope = $this->house->only(['server_key', 'driver_key', 'driver_profile']);
        $guild = GameGuild::query()->create([...$scope, 'external_id' => '7', 'source_created_at' => 10,
            'data' => [], 'name' => 'Test Guild', 'name_normalized' => 'test guild', 'leader_id' => '100',
            'last_sync_run_id' => 1, 'observed_at' => now()]);
        $this->driver->snapshot = new HouseSnapshotData([
            [...$source, 'guild_external_id' => '7', 'acquisition_operation_id' => 'original-purchase'],
        ]);
        $this->driver->guildLifecycle = new GuildLifecycleSnapshotData('100', [
            ['id' => '100', 'name' => 'Leader', 'account' => '100', 'rank' => '3', 'role' => 3,
                'level' => 20, 'eligible' => true],
            ['id' => '200', 'name' => 'Member', 'account' => '200', 'rank' => '1', 'role' => 1,
                'level' => 20, 'eligible' => true],
        ], null, false, true);

        return [$seller, $owner, $guild];
    }

    private function enableListingFee(string $mode): void
    {
        config()->set([
            'game-houses.sales.listing_fee_enabled' => true,
            'game-houses.sales.listing_fee_mode' => $mode,
            'game-houses.sales.listing_fee_gold' => 25,
        ]);
        $this->bridge->additionalOperations = [
            ...$this->bridge->additionalOperations, ...array_values(HouseListingFee::OPERATIONS),
        ];
    }

    private function confirmListingFee(GameBridgeOperation $command, string $state): void
    {
        $this->acknowledgeListingFee($command, $state);
        $this->assertNotNull($command->refresh()->finalized_at);
    }

    private function acknowledgeListingFee(GameBridgeOperation $command, string $state): void
    {
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'completed';
        $this->bridge->resultData[$command->id] = [
            ...json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR), 'reservationState' => $state,
        ];
        app(ReconcileGameBridgeOperation::class)->run($command);
    }

    private function confirm(GameBridgeOperation $command): void
    {
        $action = HouseAuctionAction::query()->where('bridge_operation_id', $command->id)->sole();
        $hold = HouseAuctionHold::query()->findOrFail($action->hold_id);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'completed';
        $this->bridge->resultData[$command->id] = ['reservationId' => $hold->reservation_id,
            'amount' => (string) $action->amount, 'recordedAt' => (string) time(), 'guildId' => '0',
            'houseId' => $this->house->external_id, 'ownerId' => $hold->external_character_id];
        if (in_array($command->operation, ['house.sale.reserve.v1', 'house.sale.settle.v1'], true)) {
            $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
            $this->bridge->resultData[$command->id] += ['sellerGuid' => $payload['sellerGuid'],
                'sellerAccountId' => $payload['sellerAccountId'], 'sellerGuildId' => $payload['sellerGuildId'],
                'listingRevision' => $payload['listingRevision'], 'previousAmount' => $payload['expectedHeld']];
        }
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertNotNull($command->refresh()->finalized_at);
    }
}
