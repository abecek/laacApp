<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\ItemShop\CheckoutShopOrder;
use App\Application\ItemShop\DispatchShopOrders;
use App\Application\ItemShop\ShopCatalog;
use App\Application\ItemShop\ShopPoints;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\ItemShop\ShopOrderState;
use App\Domain\ItemShop\ShopProductType;
use App\Livewire\Public\ItemShop\ShopIndex;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\ItemShop\ShopOrder;
use App\Models\ItemShop\ShopProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

final class ItemShopTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBridgeTransport $bridge;

    private User $buyer;

    private GameCharacter $character;

    private ShopProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'game-driver.driver' => 'guild-test',
            'game-driver.profile' => 'test',
            'game-driver.server_key' => 'primary',
            'game-bridge.enabled' => true,
            'item-shop.enabled' => true,
            'item-shop.guest_catalog' => false,
            'item-shop.town_id' => 3,
            'item-shop.currency_name' => 'Silver Marks',
        ]);
        $bridge = $this->bridge = new FakeGameBridgeTransport;
        $bridge->additionalOperations = ['delivery.parcel.v1', 'delivery.premium.v2'];
        $driver = new FakeGuildDriver;
        $driver->bridge = $bridge;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $scope = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test'];
        $this->buyer = User::factory()->create();
        $this->buyer->gameAccountLinks()->create([
            ...$scope, 'status' => GameAccountLinkStatus::Active, 'external_account_id' => '9',
        ]);
        $this->character = GameCharacter::query()->create([
            ...$scope,
            'external_account_id' => '9',
            'external_character_id' => '19',
            'name' => 'Sample Knight',
            'name_normalized' => 'sample knight',
            'level' => 20,
            'experience' => '200',
            'vocation_key' => '1',
            'sex_key' => 'male',
            'visible' => true,
            'privileged' => false,
        ]);
        $this->product = ShopProduct::query()->create([
            'sku' => 'health-potions',
            'name' => 'Health potions',
            'description' => 'A supply of potions.',
            'state' => 'active',
            'type' => ShopProductType::Item,
            'price' => 40,
            'definition' => ['items' => [['id' => 7618, 'count' => 100, 'name' => 'Potion', 'action_id' => '1234']]],
        ]);
        app(ShopPoints::class)->record($this->buyer->id, 'adjust', 500, 0, reason: 'Opening balance');
    }

    public function test_both_themes_show_balance_and_protect_catalog_for_guests_by_default(): void
    {
        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->get('/shop')->assertRedirect(route('login.show'));
            $this->get('/')->assertDontSee(route('shop.index'));
            config(['item-shop.guest_catalog' => true]);
            $this->get('/shop')->assertOk()->assertSee('Health potions')->assertSee('A supply of potions.')
                ->assertDontSee('Available shop balance');
            config(['item-shop.guest_catalog' => false]);

            $this->actingAs($this->buyer)->get('/account')->assertOk()
                ->assertSee('500 Silver Marks')->assertSee(route('account.purchases'))
                ->assertSee('data-public-theme="'.$theme.'"', false);
            $this->get('/account/purchases')->assertOk()
                ->assertSee('You have no purchases yet.')
                ->assertSee('data-public-back-link class="laac-link text-sm font-medium"', false);
            auth()->forgetGuards();
            $this->flushSession();
        }
    }

    public function test_main_and_harbor_storefronts_sort_by_position_and_keep_ties_stable(): void
    {
        config([
            'themes.public.active' => 'main',
            'themes.public.preview_enabled' => true,
            'item-shop.guest_catalog' => true,
        ]);
        $this->product->update(['sort_order' => 10]);
        $this->product->replicate()->fill([
            'sku' => 'starter-supplies',
            'name' => 'Zebra Starter Supplies',
            'state' => 'paused',
            'sort_order' => 5,
        ])->save();
        $this->product->replicate()->fill([
            'sku' => 'extra-supplies',
            'name' => 'Apple Extra Supplies',
        ])->save();
        $this->product->replicate()->fill([
            'sku' => 'hidden-supplies',
            'name' => 'Hidden Test Supplies',
            'state' => 'disabled',
            'sort_order' => 0,
        ])->save();

        foreach (['/shop', '/harbor/shop'] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeTextInOrder(['Zebra Starter Supplies', 'Health potions', 'Apple Extra Supplies'])
                ->assertDontSee('Hidden Test Supplies');
        }
    }

    public function test_catalog_shows_the_promotion_description_below_the_purchase_row(): void
    {
        $this->actingAs($this->buyer);
        $this->product->update([
            'promotion_price' => 30,
            'promotion_starts_at' => now()->subHour(),
            'promotion_ends_at' => now()->addHour(),
            'promotion_description' => 'Offer ends tonight.',
        ]);

        $this->get('/shop')->assertOk()->assertSeeInOrder([
            '30 Silver Marks',
            'wire:click="review('.$this->product->id.')"',
            'Offer ends tonight.',
        ], false);
    }

    public function test_purchase_history_back_uses_the_previous_public_page_or_account_dashboard(): void
    {
        $this->actingAs($this->buyer);
        $history = route('account.purchases');
        $shop = route('shop.index', ['page' => 2]);
        $account = route('account.dashboard');

        $this->get($history, ['referer' => $shop])
            ->assertOk()->assertSeeInOrder(['data-public-back-link', 'href="'.$shop.'">Back</a>'], false);

        foreach (['https://external.test/shop', $history.'?page=2'] as $referer) {
            $this->get($history, ['referer' => $referer])
                ->assertOk()->assertSeeInOrder(['data-public-back-link', 'href="'.$account.'">Back</a>'], false);
        }
        $this->get($history)->assertOk()
            ->assertSeeInOrder(['data-public-back-link', 'href="'.$account.'">Back</a>'], false);

        config(['themes.public.preview_enabled' => true]);
        $harborShop = url('/harbor/shop?page=2');
        $this->get('/harbor/account/purchases', ['referer' => $harborShop])
            ->assertOk()->assertSeeInOrder(['data-public-back-link', 'href="'.$harborShop.'">Back</a>'], false);
    }

    public function test_purchase_history_shows_the_full_order_id_only_to_its_buyer(): void
    {
        $this->actingAs($this->buyer);
        config(['themes.public.preview_enabled' => true]);
        $order = $this->buy((string) Str::uuid());
        $otherOrder = $order->replicate();
        $otherOrder->fill([
            'id' => (string) Str::ulid(),
            'user_id' => User::factory()->create()->id,
            'checkout_key' => (string) Str::uuid(),
        ])->save();

        $this->get('/harbor/account/purchases')->assertOk()
            ->assertSeeTextInOrder(['Order ID', $order->id])
            ->assertDontSee($otherOrder->id);
    }

    public function test_purchase_history_displays_eight_orders_per_page(): void
    {
        $this->actingAs($this->buyer);
        app(ShopPoints::class)->record($this->buyer->id, 'adjust', 600, 0, reason: 'Opening balance');

        for ($number = 1; $number <= 9; $number++) {
            $this->product->update(['name' => 'Purchase sample '.$number]);
            $this->buy((string) Str::uuid())->update(['created_at' => now()->addSeconds($number)]);
        }

        $orders = array_map(fn (int $number): string => 'Purchase sample '.$number, range(9, 2));
        $nextPage = route('account.purchases', ['page' => 2]);
        $defaultView = Paginator::$defaultView;
        Paginator::defaultView('livewire::tailwind');

        try {
            $this->get('/account/purchases')->assertOk()
                ->assertSeeTextInOrder($orders)
                ->assertDontSee('Purchase sample 1')
                ->assertSee('href="'.$nextPage.'" rel="next"', false);
        } finally {
            Paginator::defaultView($defaultView);
        }

        $this->get('/account/purchases?page=2')->assertOk()
            ->assertSee('Purchase sample 1')
            ->assertDontSee('Purchase sample 2');
    }

    public function test_purchase_history_displays_delivery_time_only_for_delivered_orders(): void
    {
        $this->actingAs($this->buyer);
        $this->buy((string) Str::uuid())->update([
            'state' => ShopOrderState::Delivered,
            'created_at' => '2026-12-02 12:00:00',
            'completed_at' => '2026-12-02 12:05:00',
        ]);
        $this->buy((string) Str::uuid())->update([
            'state' => ShopOrderState::Failed,
            'created_at' => '2026-12-02 11:00:00',
            'completed_at' => '2026-12-02 11:05:00',
        ]);

        $this->get('/account/purchases')->assertOk()->assertSeeTextInOrder([
            'Bought at', '2026-12-02 12:00 UTC', 'Delivered at', '2026-12-02 12:05 UTC',
            'Bought at', '2026-12-02 11:00 UTC', 'Delivered at', '—',
        ])->assertDontSee('2026-12-02 11:05 UTC');
    }

    public function test_livewire_confirmation_shows_total_and_accepts_a_player_confirmed_order(): void
    {
        $this->actingAs($this->buyer);
        Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->set('quantity', 3)
            ->assertSee('300 × Potion')->assertSee('120 Silver Marks')->assertSee('Sample Knight')
            ->set('character', $this->character->id)
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertRedirect(route('account.purchases'));
        $this->assertSame(120, ShopOrder::query()->sole()->points);
    }

    public function test_premium_targets_the_linked_account_even_without_characters(): void
    {
        $this->actingAs($this->buyer);
        $this->product->update([
            'name' => 'Three days of Premium',
            'type' => ShopProductType::Premium,
            'definition' => ['days' => 3],
        ]);
        $this->character->delete();
        config(['game-account.reconciliation.enabled' => false]);
        $link = $this->buyer->gameAccountLinks()->sole();
        $link->update(['premium_ends_at' => 0]);
        $otherLink = User::factory()->create()->gameAccountLinks()->create([
            ...$link->only(['server_key', 'driver_key', 'driver_profile', 'status']),
            'external_account_id' => '42',
            'premium_ends_at' => 0,
        ]);
        $this->get('/account')->assertOk()->assertSeeTextInOrder(['Premium', 'Inactive']);

        $page = Livewire::test(ShopIndex::class)->call('review', $this->product->id)->set('quantity', 2);
        $page->assertSee('Premium days: 6')->assertDontSee('Recipient character');
        $page->call('confirm')->assertHasNoErrors()->assertRedirect(route('account.purchases'));

        $order = ShopOrder::query()->sole();
        $this->assertSame('9', $order->account_id);
        $this->assertNull($order->character_id);
        $this->assertNull($order->character_name);
        app(DispatchShopOrders::class)->run();
        $command = GameBridgeOperation::query()->sole();
        $this->assertSame('delivery.premium.v2', $command->operation);
        $this->assertSame([
            'deliveryId' => $order->id,
            'accountId' => '9',
            'value' => '6',
        ], json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR));

        $expiry = now()->addDays(6)->timestamp;
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultData[$command->id] = [
            'deliveryId' => $order->id,
            'accountId' => '9',
            'premiumEndsAt' => (string) $expiry,
        ];
        app(ReconcileGameBridgeOperation::class)->run($command);
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());

        $this->assertSame(ShopOrderState::Delivered, $order->refresh()->state);
        $this->assertSame(['available' => 420, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
        $this->assertDatabaseCount('shop_order_mail', 1);
        $this->assertSame($expiry, $link->refresh()->premium_ends_at);
        $this->assertSame(0, $otherLink->refresh()->premium_ends_at);
        $this->get('/account')->assertOk()->assertSeeTextInOrder(['Premium', 'Active'])->assertDontSeeText('Inactive');
        $this->get('/account/purchases')->assertOk()->assertSeeTextInOrder(['Three days of Premium', 'Game account']);
    }

    public function test_older_premium_receipt_preserves_the_later_expiry(): void
    {
        $this->product->update(['type' => ShopProductType::Premium, 'definition' => ['days' => 3]]);
        $earlierOrder = $this->buy((string) Str::uuid());
        $laterOrder = $this->buy((string) Str::uuid());
        app(DispatchShopOrders::class)->run();

        $laterExpiry = now()->addDays(18)->timestamp;
        foreach ([[$laterOrder, $laterExpiry], [$earlierOrder, now()->addDays(9)->timestamp]] as [$order, $expiry]) {
            $command = GameBridgeOperation::query()->findOrFail($order->refresh()->bridge_operation_id);
            $this->bridge->states[$command->id] = 'applied';
            $this->bridge->resultData[$command->id] = [
                'deliveryId' => $order->id,
                'accountId' => '9',
                'premiumEndsAt' => (string) $expiry,
            ];
            app(ReconcileGameBridgeOperation::class)->run($command);
            $this->assertSame(ShopOrderState::Delivered, $order->refresh()->state);
        }

        $this->assertSame($laterExpiry, $this->buyer->gameAccountLinks()->sole()->premium_ends_at);
    }

    public function test_premium_requires_an_active_link_and_bridge_support_for_account_delivery(): void
    {
        $this->actingAs($this->buyer);
        $this->product->update(['type' => ShopProductType::Premium, 'definition' => ['days' => 3]]);
        $this->bridge->additionalOperations = ['delivery.premium.v1'];
        $page = Livewire::test(ShopIndex::class)->call('review', $this->product->id);
        $page->call('confirm')->assertHasErrors(['checkout'])->assertSee('This purchase is no longer available.');

        $this->bridge->additionalOperations = ['delivery.premium.v2'];
        $this->buyer->gameAccountLinks()->delete();
        $page->call('confirm')->assertHasErrors(['checkout'])
            ->assertSee('Link a game account before buying Premium Time.');

        $this->assertDatabaseCount('shop_orders', 0);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
    }

    public function test_order_survives_scheduler_and_lost_bridge_response_without_repeating_the_charge(): void
    {
        $key = (string) Str::uuid();
        $order = $this->buy($key);
        $this->assertSame($order->id, $this->buy($key)->id);
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->assertSame(['available' => 380, 'reserved' => 120], app(ShopPoints::class)->getBalance($this->buyer->id));

        $this->artisan('shop:process-orders')->assertSuccessful();
        $this->artisan('shop:process-orders')->assertSuccessful();
        $command = GameBridgeOperation::query()->sole();
        $this->assertStringContainsString('7618:100:1234', $command->payload);
        $this->bridge->lostResponse = true;
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame(ShopOrderState::Pending, $order->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);

        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultData[$command->id] = [
            'deliveryId' => $order->id, 'playerId' => '19', 'accountId' => '9', 'townName' => 'Thais',
        ];
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());
        $this->assertSame(ShopOrderState::Delivered, $order->refresh()->state);
        $this->assertSame('Thais', $order->town_name);
        $this->assertSame(['available' => 380, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
        $this->assertDatabaseCount('shop_order_mail', 1);
        $this->assertDatabaseCount('shop_point_entries', 3);
        $this->artisan('shop:process-orders')->assertSuccessful();
        $this->assertDatabaseHas('shop_order_mail', ['shop_order_id' => $order->id, 'attempts' => 1, 'error' => null]);
        $this->assertDatabaseMissing('shop_order_mail', ['shop_order_id' => $order->id, 'sent_at' => null]);

        $this->expectException(ValidationException::class);
        app(DispatchShopOrders::class)->retry($order->id);
    }

    public function test_source_refusal_releases_points_and_ownership_is_rechecked(): void
    {
        $order = $this->buy((string) Str::uuid());
        app(DispatchShopOrders::class)->run();
        $command = GameBridgeOperation::query()->sole();
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'character_unavailable';
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());

        $this->assertSame(ShopOrderState::Failed, $order->refresh()->state);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
        $this->character->update(['external_account_id' => '33']);
        $this->expectException(ValidationException::class);
        $this->buy((string) Str::uuid());
    }

    public function test_depot_full_can_retry_with_the_same_business_identity(): void
    {
        $order = $this->buy((string) Str::uuid());
        app(DispatchShopOrders::class)->run();
        $first = GameBridgeOperation::query()->sole();
        $this->bridge->states[$first->id] = 'rejected';
        $this->bridge->resultCodes[$first->id] = 'depot_full';
        app(ReconcileGameBridgeOperation::class)->run($first);
        $this->assertSame(ShopOrderState::Retryable, $order->refresh()->state);
        app(DispatchShopOrders::class)->retry($order->id);
        app(DispatchShopOrders::class)->run();
        $second = GameBridgeOperation::query()->findOrFail($order->refresh()->bridge_operation_id);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($first->payload, $second->payload);
        $this->assertSame(['available' => 380, 'reserved' => 120], app(ShopPoints::class)->getBalance($this->buyer->id));
    }

    private function buy(string $key): ShopOrder
    {
        $catalog = app(ShopCatalog::class);

        return app(CheckoutShopOrder::class)->buy(
            $this->buyer,
            $this->product->id,
            $this->character->id,
            3,
            $catalog->getRevision($this->product, $catalog->getPrice($this->product)),
            $key,
        );
    }
}
