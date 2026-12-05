<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\Data\GameCharacterDeliveryData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\ItemShop\CheckoutShopOrder;
use App\Application\ItemShop\Contracts\StandaloneParcelProviderInterface;
use App\Application\ItemShop\Contracts\StandaloneParcelTransportInterface;
use App\Application\ItemShop\Data\StandaloneParcelReceipt;
use App\Application\ItemShop\Data\StandaloneParcelRequest;
use App\Application\ItemShop\DispatchShopOrders;
use App\Application\ItemShop\ShopAvailability;
use App\Application\ItemShop\ShopCatalog;
use App\Application\ItemShop\ShopImages;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ShopPurchaseAccess;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\ItemShop\ShopOrderState;
use App\Domain\ItemShop\ShopProductType;
use App\Livewire\Public\ItemShop\ShopIndex;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\ItemShop\ShopOrder;
use App\Models\ItemShop\ShopProduct;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    private FakeGuildDriver $driver;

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
            'item-shop.delivery_backend' => 'bridge',
            'item-shop.guest_catalog' => false,
            'item-shop.default_town_id' => 3,
            'item-shop.use_character_town' => false,
            'item-shop.currency_name' => 'Silver Marks',
        ]);
        $bridge = $this->bridge = new FakeGameBridgeTransport;
        $bridge->additionalOperations = ['delivery.parcel.v1', 'delivery.premium.v2'];
        $driver = $this->driver = new FakeGuildDriver;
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

    public function test_storefront_warns_below_the_balance_while_the_game_bridge_is_unavailable(): void
    {
        $this->actingAs($this->buyer);
        config(['themes.public.preview_enabled' => true]);
        $buyAction = 'wire:click="review('.$this->product->id.')"';
        $notice = 'Sorry, the game server is currently unavailable. You can buy shop products once it is back online.';

        $this->bridge->stale = true;
        foreach (['/shop', '/harbor/shop'] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeTextInOrder(['Available shop balance', $notice, 'Health potions', 'Currently unavailable'])
                ->assertDontSee($buyAction, false);
        }

        $this->bridge->stale = false;
        $this->bridge->additionalOperations = [];
        $this->get('/shop')->assertOk()->assertDontSeeText($notice)->assertDontSee($buyAction, false);

        $this->bridge->additionalOperations = ['delivery.parcel.v1'];
        $this->get('/shop')->assertOk()->assertDontSeeText($notice)->assertSee($buyAction, false);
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

    public function test_suspension_after_review_blocks_item_checkout_and_shows_the_reason(): void
    {
        $this->actingAs($this->buyer);
        $page = Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->set('character', $this->character->id);
        User::query()->whereKey($this->buyer->id)->update(['status' => PublicUserStatus::Suspended->value]);

        try {
            $this->buy((string) Str::uuid());
            $this->fail('A suspended account must not reserve points.');
        } catch (ValidationException $exception) {
            $this->assertSame([ShopPurchaseAccess::SUSPENDED_MESSAGE], $exception->errors()['checkout']);
        }

        $this->buyer->refresh();
        $page->call('confirm')->assertHasErrors(['checkout'])->assertSeeText(ShopPurchaseAccess::SUSPENDED_MESSAGE);
        $this->assertDatabaseCount('shop_orders', 0);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
    }

    public function test_suspension_notice_survives_the_livewire_redirect_from_item_shop(): void
    {
        $page = $this->actingAs($this->buyer)->get('/shop')->assertOk();
        $markup = (string) $page->getContent();
        $this->assertSame(1, preg_match('/<div[^>]*wire:name="public\.item-shop\.shop-index"[^>]*>/', $markup, $tag));
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $tag[0], $attributes));

        $this->buyer->update(['status' => PublicUserStatus::Suspended]);
        $this->withHeader('X-Livewire', 'true')->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => html_entity_decode($attributes[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'review', 'params' => [$this->product->id]]],
            ]],
        ])->assertRedirect(route('login.show'))->assertSessionHas('error', ShopPurchaseAccess::SUSPENDED_MESSAGE);

        $this->get('/login')->assertOk()->assertSeeText(ShopPurchaseAccess::SUSPENDED_MESSAGE);
        $this->flushHeaders();
        $this->get('/login')->assertOk()->assertSeeText(ShopPurchaseAccess::SUSPENDED_MESSAGE);
        $this->get('/login')->assertOk()->assertDontSeeText(ShopPurchaseAccess::SUSPENDED_MESSAGE);
        $this->assertGuest('web');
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

    public function test_cosmetic_previews_show_both_variants_and_follow_the_selected_character(): void
    {
        $this->actingAs($this->buyer);
        $this->product->update([
            'type' => ShopProductType::Mount,
            'definition' => [
                'id' => 7, 'shared_image' => false, 'image' => 'item-shop/images/wolf.png',
                'previews' => [
                    'female' => ['image' => 'item-shop/images/female-wolf.png'],
                    'male' => ['image' => 'item-shop/images/male-wolf.png'],
                ],
            ],
        ]);
        $female = route('shop.image', ['image' => 'female-wolf.png']);
        $male = route('shop.image', ['image' => 'male-wolf.png']);
        $fallback = route('shop.image', ['image' => 'wolf.png']);
        $this->get('/shop')->assertOk()->assertSee($female)->assertSee($male)->assertDontSee($fallback);

        $this->character->update(['sex_key' => '0']);
        Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->set('character', $this->character->id)
            ->assertViewHas('previewSex', '0');
        $images = app(ShopImages::class);
        $this->assertSame(['female' => $female], $images->getProductPreviews($this->product, '0'));
        $this->assertSame(['male' => $male], $images->getProductPreviews($this->product, 'male'));

        $definition = $this->product->definition;
        unset($definition['previews']['female']);
        $this->product->update(['definition' => $definition]);
        $this->assertSame(['female' => $fallback], $images->getProductPreviews($this->product, 'female'));

        unset($definition['shared_image']);
        $this->product->update(['definition' => $definition]);
        $this->assertSame(['shared' => $fallback], $images->getProductPreviews($this->product));
    }

    public function test_outfit_look_types_are_queued_together_and_legacy_orders_retain_the_original_operation(): void
    {
        $operations = ['delivery.outfit.v1', 'delivery.outfit.v2', 'delivery.addon.v2'];
        $this->bridge->additionalOperations = $operations;
        $this->product->update(['type' => ShopProductType::Outfit, 'definition' => ['id' => 135]]);
        $this->assertFalse(app(ShopAvailability::class)->isSaleable($this->product, $operations));
        $lookTypes = ['female_look_type' => 143, 'male_look_type' => 135];
        $this->product->update(['definition' => $lookTypes]);
        $this->assertFalse(app(ShopAvailability::class)->isSaleable($this->product, ['delivery.outfit.v1']));

        $legacy = $this->buy((string) Str::uuid(), 1);
        $legacy->lines()->sole()->update(['definition' => ['id' => 135]]);
        $outfit = $this->buy((string) Str::uuid(), 1);
        $this->product->update(['type' => ShopProductType::Addon, 'definition' => $lookTypes + ['addon' => 2]]);
        $addon = $this->buy((string) Str::uuid(), 1);
        $this->product->update(['definition' => ['female_look_type' => 150, 'male_look_type' => 160, 'addon' => 1]]);

        $this->artisan('shop:process-orders')->assertSuccessful();
        $variants = ['femaleLookType' => '143', 'maleLookType' => '135'];
        foreach ([
            [$legacy, 'delivery.outfit.v1', ['value' => '135', 'addon' => '0']],
            [$outfit, 'delivery.outfit.v2', $variants + ['addon' => '0']],
            [$addon, 'delivery.addon.v2', $variants + ['addon' => '2']],
        ] as [$order, $operation, $fields]) {
            $command = GameBridgeOperation::query()->findOrFail($order->refresh()->bridge_operation_id);
            $payload = ['deliveryId' => $order->id, 'accountId' => '9', 'playerId' => '19'];
            $this->assertSame($operation, $command->operation);
            $this->assertSame($payload + $fields, json_decode($command->payload, true));
            $this->bridge->states[$command->id] = 'applied';
            $this->bridge->resultData[$command->id] = $payload;
            app(ReconcileGameBridgeOperation::class)->run($command);
            $this->assertSame(ShopOrderState::Delivered, $order->refresh()->state);
        }
    }

    public function test_character_town_is_previewed_and_retained_for_dispatch(): void
    {
        config(['item-shop.use_character_town' => true]);
        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(7, 'Thais', 20);

        $this->actingAs($this->buyer);
        Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->assertSee('Select a character to see the delivery depot.')
            ->set('character', $this->character->id)
            ->assertSee('Delivery depot: Thais')
            ->call('confirm')->assertRedirect(route('account.purchases'));

        $this->assertSame(7, ShopOrder::query()->sole()->town_id);
        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(11, 'Venore', 20);
        $this->artisan('shop:process-orders')->assertSuccessful();
        $command = GameBridgeOperation::query()->sole();
        $this->assertSame('7', json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR)['townId']);
    }

    public function test_character_town_must_be_known_and_confirmed_before_points_are_reserved(): void
    {
        config(['item-shop.use_character_town' => true]);
        $this->actingAs($this->buyer);
        $checkout = Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->set('character', $this->character->id);

        $checkout->call('confirm')->assertHasErrors(['character'])
            ->assertSee('The selected character’s home town could not be determined.');

        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(7, 'Thais', 20);
        $checkout->call('review', $this->product->id)->set('character', $this->character->id);
        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(11, 'Venore', 20);
        $checkout->call('confirm')->assertHasErrors(['checkout'])->assertSee('Delivery depot: Venore');

        $this->assertDatabaseCount('shop_orders', 0);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
    }

    public function test_excluded_home_town_uses_the_default_depot(): void
    {
        config(['item-shop.use_character_town' => true, 'item-shop.excluded_town_ids' => '1,7']);
        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(7, 'Rookgaard', 20);

        $this->actingAs($this->buyer);
        Livewire::test(ShopIndex::class)->call('review', $this->product->id)->set('character', $this->character->id)
            ->assertSee('Delivery depot: #3')->assertDontSee('Rookgaard')
            ->call('confirm')->assertRedirect(route('account.purchases'));

        $this->assertSame(3, ShopOrder::query()->sole()->town_id);
    }

    public function test_parcel_checkout_checks_the_current_source_level_even_with_a_fixed_depot(): void
    {
        config(['item-shop.minimum_character_level' => 15]);
        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(7, 'Thais', 14);
        $this->actingAs($this->buyer);
        $checkout = Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->set('character', $this->character->id);
        $message = 'The selected character must be at least level 15 to buy this offer.';

        $checkout->assertSee($message)->call('confirm')->assertHasErrors(['character'])->assertSee($message);
        $this->assertDatabaseCount('shop_orders', 0);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));

        $this->driver->characterDelivery[9][19] = new GameCharacterDeliveryData(7, 'Thais', 15);
        $checkout->call('confirm')->assertRedirect(route('account.purchases'));
        $this->assertSame(3, ShopOrder::query()->sole()->town_id);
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

    public function test_uncertain_parcel_delivery_preserves_the_reservation_and_blocks_redelivery(): void
    {
        $order = $this->buy((string) Str::uuid());
        $balance = app(ShopPoints::class)->getBalance($this->buyer->id);
        app(DispatchShopOrders::class)->run();
        $command = GameBridgeOperation::query()->sole();
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'delivery_requires_review';
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());

        $this->assertSame(ShopOrderState::Review, $order->refresh()->state);
        $this->assertNull($order->completed_at);
        $this->assertSame($balance, app(ShopPoints::class)->getBalance($this->buyer->id));
        $this->expectException(ValidationException::class);
        app(DispatchShopOrders::class)->retry($order->id);
    }

    public function test_purchase_history_explains_a_missing_base_outfit_and_released_points(): void
    {
        $this->actingAs($this->buyer);
        config(['themes.public.preview_enabled' => true]);
        $this->bridge->additionalOperations[] = 'delivery.addon.v2';
        $this->product->update([
            'name' => 'Oriental addon',
            'type' => ShopProductType::Addon,
            'definition' => ['female_look_type' => 150, 'male_look_type' => 146, 'addon' => 1],
        ]);
        $order = $this->buy((string) Str::uuid(), 1);
        $message = 'The selected character needs the base outfit. Your reserved points are available again.';
        $this->get('/account/purchases')->assertOk()->assertDontSeeText($message);

        app(DispatchShopOrders::class)->run();
        $command = GameBridgeOperation::query()->sole();
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'outfit_required';
        app(ReconcileGameBridgeOperation::class)->run($command);

        $this->assertSame(ShopOrderState::Failed, $order->refresh()->state);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
        $this->get('/account/purchases')->assertOk()
            ->assertSeeTextInOrder(['Oriental addon', 'Delivery declined', $message])
            ->assertDontSee('outfit_required');
        $this->get('/harbor/pl/account/purchases')->assertOk()
            ->assertSeeText('Wybrana postać musi mieć bazowy strój.');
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

    public function test_standalone_order_keeps_its_backend_and_settles_only_a_matching_receipt(): void
    {
        $this->configureStandalone();
        $order = $this->buy((string) Str::uuid(), 1);
        $processor = app(DispatchShopOrders::class);
        config(['item-shop.delivery_backend' => 'bridge', 'item-shop.enabled' => false]);
        $processor->run();
        $source = DB::connection('parcel_test')->table('laac_parcel_deliveries');
        $this->assertSame(1, $source->count());
        $this->assertSame('19', (string) $source->value('player_id'));
        $this->assertSame(1234, (int) $source->value('action_id'));
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $source->update(['state' => 'review', 'result_code' => 'interrupted_delivery']);
        $processor->run();
        $this->assertSame(ShopOrderState::Review, $order->refresh()->state);
        $this->assertSame(40, app(ShopPoints::class)->getBalance($this->buyer->id)['reserved']);
        $source->update(['player_id' => 999, 'state' => 'delivered']);
        $processor->run();
        $this->assertSame('parcel_envelope_mismatch', $order->refresh()->result_code);
        $source->update(['player_id' => 19, 'result_code' => 'parcel_delivered']);
        $processor->run();
        $processor->run();
        $this->assertSame(ShopOrderState::Delivered, $order->refresh()->state);
        $this->assertSame(['available' => 460, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
        $this->assertDatabaseCount('shop_order_mail', 1);
    }

    public function test_custom_parcel_driver_sets_limits_and_only_settles_orders_in_its_scope(): void
    {
        $this->configureStandalone();
        $original = $this->buy((string) Str::uuid(), 1);
        $transport = $this->createMock(StandaloneParcelTransportInterface::class);
        $transport->method('hasHeartbeat')->willReturn(true);
        $transport->method('supportsUnits')->willReturnMap([[12, true]]);
        $transport->method('supportsTown')->willReturnMap([[105, true]]);
        $registry = app(GameDriverRegistry::class);
        $registry->register('custom', function (string $profile) use ($transport): GameDriverInterface {
            $driver = $this->createStubForIntersectionOfInterfaces([
                GameDriverInterface::class, StandaloneParcelProviderInterface::class,
            ]);
            $driver->method('descriptor')->willReturn(new GameDriverDescriptor(
                'custom', 'Custom parcels', 'test/parcels', '1.0', GameDriverApiVersion::CURRENT,
                $profile, [GameDriverCapability::StandaloneParcelDelivery],
            ));
            $driver->method('standaloneParcelTransport')->willReturn($transport);
            self::assertInstanceOf(GameDriverInterface::class, $driver);

            return $driver;
        });
        config(['game-driver.driver' => 'custom', 'game-driver.profile' => 'first', 'item-shop.default_town_id' => 105]);
        $scope = ['driver_key' => 'custom', 'driver_profile' => 'first'];
        $this->buyer->gameAccountLinks()->update($scope);
        $this->character->update($scope);
        $definition = $this->product->definition;
        $definition['items'][0]['count'] = 12;
        $this->product->update(['definition' => $definition]);
        $order = $this->buy((string) Str::uuid(), 1);
        $transport->expects($this->once())->method('exchange')->with(
            $this->callback(fn (StandaloneParcelRequest $request): bool => $request->orderId === $order->id && $request->units === 12 && $request->townId === 105),
            false,
        )->willReturn(new StandaloneParcelReceipt('delivered', 'parcel_delivered'));
        $processor = app(DispatchShopOrders::class);
        config(['game-driver.profile' => 'second']);
        $processor->run();
        config(['game-driver.profile' => 'first', 'game-driver.server_key' => 'other']);
        $processor->run();
        $this->assertSame(ShopOrderState::Pending, $order->refresh()->state);
        config(['game-driver.server_key' => 'primary']);
        $processor->run();
        $this->assertSame(ShopOrderState::Delivered, $order->refresh()->state);
        $this->assertSame(ShopOrderState::Pending, $original->refresh()->state);
    }

    public function test_standalone_storefront_offers_only_supported_items_before_confirmation(): void
    {
        $this->configureStandalone();
        $this->actingAs($this->buyer);
        config(['themes.public.preview_enabled' => true]);
        $premium = $this->product->replicate()->fill([
            'sku' => 'premium-standalone', 'type' => ShopProductType::Premium, 'definition' => ['days' => 3],
        ]);
        $premium->save();
        foreach (['/shop', '/harbor/shop'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('wire:click="review('.$this->product->id.')"', false)
                ->assertDontSee('wire:click="review('.$premium->id.')"', false);
        }
        Livewire::test(ShopIndex::class)->call('review', $this->product->id)
            ->assertSee('even if the character is offline')->assertDontSee('Offer quantity');
    }

    public function test_standalone_checkout_checks_quantity_profile_and_heartbeat_and_releases_a_known_refusal(): void
    {
        $this->configureStandalone();
        $availability = app(ShopAvailability::class);
        $source = DB::connection('parcel_test');
        $this->assertTrue($availability->isSaleable($this->product, $availability->getOperations()));
        config(['game-driver.profile' => 'tfs-1.6']);
        $this->assertSame([], $availability->getOperations());
        config(['game-driver.profile' => 'nekiro-1.5-8.6']);
        $source->table('laac_parcel_consumers')->update(['heartbeat' => time() - 90]);
        $this->assertNull($availability->getStorefrontOperations());
        $source->table('laac_parcel_consumers')->update(['heartbeat' => time()]);
        try {
            $this->buy((string) Str::uuid(), 2);
            $this->fail('Repeated standalone offers must be rejected before reservation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('checkout', $exception->errors());
        }
        $order = $this->buy((string) Str::uuid(), 1);
        $processor = app(DispatchShopOrders::class);
        $processor->run();
        $source->table('laac_parcel_deliveries')->update(['state' => 'refused', 'result_code' => 'recipient_changed']);
        $processor->run();
        $processor->run();
        $this->assertSame(ShopOrderState::Failed, $order->refresh()->state);
        $this->assertSame(['available' => 500, 'reserved' => 0], app(ShopPoints::class)->getBalance($this->buyer->id));
    }

    /** Exercise the stock profile against a dedicated, local in-memory source. */
    private function configureStandalone(): void
    {
        config(['game-driver.driver' => 'tfs', 'game-driver.profile' => 'nekiro-1.5-8.6',
            'game-bridge.enabled' => false, 'item-shop.delivery_backend' => 'globalevent',
            'game-account.runtime_connection_name' => 'parcel_test',
            'database.connections.parcel_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'username' => 'test']]);
        $scope = ['driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6'];
        $this->buyer->gameAccountLinks()->update($scope);
        $this->character->update($scope);
        $definition = $this->product->definition;
        $definition['items'][0]['count'] = 3;
        $this->product->update(['definition' => $definition]);
        $schema = Schema::connection('parcel_test');
        $schema->create('laac_parcel_consumers', function (Blueprint $table): void {
            $table->string('server_key')->primary();
            $table->integer('protocol');
            $table->integer('heartbeat');
        });
        $schema->create('laac_parcel_deliveries', function (Blueprint $table): void {
            $table->string('delivery_id')->primary();
            $table->string('server_key');
            foreach (['account_id', 'player_id', 'town_id', 'item_id', 'units', 'action_id'] as $name) {
                $table->integer($name)->nullable();
            }
            $table->string('state')->default('queued');
            $table->string('result_code')->nullable();
        });
        DB::connection('parcel_test')->table('laac_parcel_consumers')->insert([
            'server_key' => 'primary', 'protocol' => 1, 'heartbeat' => time(),
        ]);
    }

    private function buy(string $key, int $quantity = 3): ShopOrder
    {
        $catalog = app(ShopCatalog::class);

        return app(CheckoutShopOrder::class)->buy(
            $this->buyer,
            $this->product->id,
            $this->character->id,
            $quantity,
            $catalog->getRevision($this->product, $catalog->getPrice($this->product)),
            $key,
        );
    }
}
