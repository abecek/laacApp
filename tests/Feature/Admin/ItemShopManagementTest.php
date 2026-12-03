<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\ItemShop\ShopCatalogArchive;
use App\Application\ItemShop\ShopPoints;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\ItemShop\ShopOrderState;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\PublicUsers\RelationManagers\ShopOrdersRelationManager;
use App\Filament\Resources\ShopOrders\Pages\ListShopOrders;
use App\Filament\Resources\ShopPointEntries\Pages\ListShopPointEntries;
use App\Filament\Resources\ShopProducts\Pages\ListShopProducts;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\ItemShop\ShopOrder;
use App\Models\ItemShop\ShopPointEntry;
use App\Models\ItemShop\ShopProduct;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

final class ItemShopManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{bool}> */
    public static function shopVisibility(): array
    {
        return ['disabled' => [false], 'enabled' => [true]];
    }

    #[DataProvider('shopVisibility')]
    public function test_shop_navigation_only_appears_when_enabled_and_sits_before_support(bool $enabled): void
    {
        config()->set('item-shop.enabled', $enabled);
        $this->actingAs($this->superAdmin(), 'admin');

        $labels = array_values(array_map(
            static fn (NavigationGroup $group): ?string => $group->getLabel(),
            Filament::getNavigation(),
        ));
        $support = array_search('Support', $labels, true);
        $this->assertIsInt($support);

        if (! $enabled) {
            $this->assertNotContains('Item Shop', $labels);

            return;
        }

        $this->assertSame('Item Shop', $labels[$support - 1] ?? null);
    }

    public function test_admin_creates_an_offer_grants_points_and_accesses_the_operations_tables(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', true);
        $this->actingAs($this->superAdmin(), 'admin');
        $product = $this->createProduct();
        Livewire::test(ListShopProducts::class)->assertCanSeeTableRecords([$product])
            ->callAction(TestAction::make('edit')->table($product), data: ['description' => 'Updated description.'])
            ->assertHasNoErrors();
        $this->assertSame('Updated description.', $product->refresh()->description);
        Livewire::test(ListShopOrders::class)->assertSuccessful()
            ->assertSeeTextInOrder(['Order ID', 'LAAC account ID']);

        $user = User::factory()->create();
        Livewire::test(ListShopPointEntries::class)->callAction('adjust', data: [
            'account' => $user->id, 'difference' => 80, 'reason' => 'Opening reward',
        ])->assertHasNoErrors();
        $this->assertDatabaseHas('shop_wallets', ['user_id' => $user->id, 'balance' => 80, 'reserved' => 0]);
        $this->assertDatabaseHas('shop_point_entries', ['user_id' => $user->id, 'reason' => 'Opening reward']);
    }

    public function test_shop_account_links_require_permission_to_view_public_users(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', true);
        $this->actingAs($this->superAdmin(), 'admin');
        $buyer = User::factory()->create();
        $characterOrder = $this->createShopOrder($buyer, [
            'character_id' => '18',
            'character_name' => 'Buyer Knight',
        ]);
        $accountOrder = $this->createShopOrder($buyer);
        app(ShopPoints::class)->record($buyer->id, 'adjust', 80, 0, reason: 'Opening balance');

        $url = PublicUserResource::getUrl('view', ['record' => $buyer]);
        $href = 'href="'.$url.'"';
        $orders = Livewire::test(ListShopOrders::class);
        $this->assertSame(4, substr_count($orders->html(), $href));
        Livewire::test(ListShopPointEntries::class)->assertSee($href, false);

        foreach ([$characterOrder, $accountOrder] as $order) {
            $orders->mountAction(TestAction::make('view')->table($order))
                ->assertSchemaComponentExists('character_name', checkComponentUsing: fn (TextEntry $entry): bool => $entry->getUrl() === $url)
                ->unmountAction();
        }

        $viewer = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'order-viewer', 'name' => 'Order viewer']);
        $role->permissions()->attach(
            AdminPermission::query()->where('key', AdminPermissionKey::ShopOrdersView)->sole(),
        );
        $viewer->roles()->attach($role);
        $this->actingAs($viewer, 'admin');

        $restrictedOrders = Livewire::test(ListShopOrders::class);
        $restrictedOrders->assertSee('Buyer Knight')->assertDontSee($href, false);
        $restrictedOrders->mountAction(TestAction::make('view')->table($characterOrder))
            ->assertSchemaComponentExists('character_name', checkComponentUsing: fn (TextEntry $entry): bool => $entry->getUrl() === null);
        Livewire::test(ListShopPointEntries::class)->assertDontSee($href, false);
    }

    public function test_point_ledger_filters_by_account_operation_order_admin_and_date(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', true);
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $buyer = User::factory()->create();
        $order = $this->createShopOrder($buyer);
        $values = [
            'user_id' => $buyer->id,
            'kind' => 'adjust',
            'balance_change' => 80,
            'reserved_change' => 0,
            'created_at' => '2026-12-02 23:59:59',
        ];
        $adjustment = ShopPointEntry::query()->create($values + ['admin_user_id' => $admin->id]);
        $purchase = ShopPointEntry::query()->create([
            ...$values,
            'kind' => 'capture',
            'shop_order_id' => $order->id,
        ]);
        $nextDay = ShopPointEntry::query()->create([...$values, 'created_at' => '2026-12-03 00:00:00']);
        $foreign = ShopPointEntry::query()->create([...$values, 'user_id' => User::factory()->create()->id]);

        $grid = Livewire::test(ListShopPointEntries::class);
        $grid->filterTable('user_id', ['value' => (string) $buyer->id])
            ->assertCanSeeTableRecords([$adjustment, $purchase, $nextDay])
            ->assertCanNotSeeTableRecords([$foreign])
            ->filterTable('created_at', ['from' => '2026-12-02', 'to' => '2026-12-02'])
            ->assertCanSeeTableRecords([$adjustment, $purchase])
            ->assertCanNotSeeTableRecords([$nextDay])
            ->filterTable('kind', 'capture')
            ->filterTable('shop_order_id', ['value' => $order->id])
            ->assertCanSeeTableRecords([$purchase])
            ->assertCanNotSeeTableRecords([$adjustment]);

        Livewire::test(ListShopPointEntries::class)
            ->filterTable('admin_user_id', ['value' => (string) $admin->id])
            ->assertCanSeeTableRecords([$adjustment])
            ->assertCanNotSeeTableRecords([$purchase, $nextDay, $foreign]);
    }

    public function test_shop_orders_filter_combines_account_recipient_result_product_and_date(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', true);
        $this->actingAs($this->superAdmin(), 'admin');
        $buyer = User::factory()->create();
        $values = [
            'result_code' => 'depot_full',
            'character_id' => '12',
            'character_name' => 'Buyer Knight',
            'state' => ShopOrderState::Retryable,
            'created_at' => '2026-12-02 23:59:59',
        ];
        $order = $this->createShopOrder($buyer, $values);
        $foreign = $this->createShopOrder(User::factory()->create(), $values);
        $nextDay = $this->createShopOrder($buyer, [...$values, 'created_at' => '2026-12-03 00:00:00']);
        $otherResult = $this->createShopOrder($buyer, [...$values, 'result_code' => 'expired']);
        $product = $this->createProduct();
        foreach (['item' => 'potions', 'bundle' => 'starter-kit'] as $type => $sku) {
            $order->lines()->create([
                'shop_product_id' => $product->id,
                'sku' => $sku,
                'name' => $product->name,
                'type' => $type,
                'quantity' => 1,
                'unit_price' => 40,
                'definition' => [],
            ]);
        }

        Livewire::test(ListShopOrders::class)
            ->filterTable('user_id', ['value' => (string) $buyer->id])
            ->filterTable('account_id', ['value' => '9'])
            ->filterTable('character_name', ['value' => 'Buyer Knight'])
            ->filterTable('state', ShopOrderState::Retryable->value)
            ->assertCanSeeTableRecords([$order, $nextDay, $otherResult])
            ->assertCanNotSeeTableRecords([$foreign])
            ->filterTable('result_code', ['value' => 'depot_full'])
            ->filterTable('created_at', ['from' => '2026-12-02', 'to' => '2026-12-02'])
            ->assertCanSeeTableRecords([$order])
            ->assertCanNotSeeTableRecords([$nextDay, $otherResult])
            ->filterTable('product', ['type' => 'item', 'sku' => 'potions'])
            ->assertCanSeeTableRecords([$order])
            ->filterTable('product', ['type' => 'item', 'sku' => 'starter-kit'])
            ->assertCanNotSeeTableRecords([$order]);
    }

    public function test_public_user_shop_orders_grid_is_scoped_and_permission_protected(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', true);
        $this->actingAs($this->superAdmin(), 'admin');
        $buyer = User::factory()->create();
        $order = $this->createShopOrder($buyer, ['state' => ShopOrderState::Retryable, 'attempts' => 1]);
        $otherOrder = $this->createShopOrder(User::factory()->create());

        $profile = ['record' => $buyer->getRouteKey()];
        Livewire::test(ViewPublicUser::class, $profile)->assertSee('Shop Orders');

        $relation = ['ownerRecord' => $buyer, 'pageClass' => ViewPublicUser::class];
        $grid = Livewire::withoutLazyLoading()->test(ShopOrdersRelationManager::class, $relation);
        $grid->assertCanSeeTableRecords([$order])->assertCanNotSeeTableRecords([$otherOrder]);
        $grid->assertSee($order->id);
        $view = TestAction::make('view')->table($order);
        $grid->mountAction($view)->assertActionMounted($view)->assertSchemaComponentExists('bridge_operation_id');
        $grid->unmountAction();
        $grid->callAction(TestAction::make('retry')->table($order))->assertHasNoErrors();
        $this->assertSame(ShopOrderState::Pending, $order->refresh()->state);

        $viewer = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'public-account-viewer', 'name' => 'Public account viewer']);
        $permission = AdminPermission::query()->where('key', AdminPermissionKey::PublicUsersView)->sole();
        $role->permissions()->attach($permission);
        $viewer->roles()->attach($role);
        $this->actingAs($viewer, 'admin');

        Livewire::test(ViewPublicUser::class, $profile)->assertDontSee('Shop Orders');
        Livewire::test(ShopOrdersRelationManager::class, $relation)->assertForbidden();
    }

    public function test_public_user_view_adjusts_only_the_viewed_wallet_and_preserves_reservations(): void
    {
        $this->withoutVite();
        config()->set(['item-shop.enabled' => true, 'item-shop.currency_name' => 'Royal tokens']);
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $user = User::factory()->create();
        $points = app(ShopPoints::class);
        $points->record($user->id, 'adjust', 80, 20);
        $action = TestAction::make('adjust')->schemaComponent('shopBalance', 'infolist');

        $page = Livewire::test(ViewPublicUser::class, ['record' => $user->getRouteKey()]);
        $page->assertSeeInOrder(['Royal tokens', 'Available points', '60', 'Reserved points', '20']);
        $page->assertActionVisible($action);
        $page->callAction($action, data: ['difference' => 25, 'reason' => 'Event reward'])->assertHasNoErrors();
        $page->assertSeeInOrder(['Available points', '85', 'Reserved points', '20']);
        $page->callAction($action, data: ['difference' => -10, 'reason' => 'Reward correction'])->assertHasNoErrors();
        $page->assertSeeInOrder(['Available points', '75', 'Reserved points', '20']);
        $page->callAction($action, data: ['difference' => -76, 'reason' => 'Invalid correction'])
            ->assertHasActionErrors(['difference']);

        $this->assertSame(['available' => 75, 'reserved' => 20], $points->getBalance($user->id));
        $this->assertDatabaseHas('shop_point_entries', [
            'user_id' => $user->id,
            'admin_user_id' => $admin->id,
            'balance_change' => -10,
            'reason' => 'Reward correction',
        ]);
        $this->assertDatabaseMissing('shop_point_entries', ['reason' => 'Invalid correction']);
    }

    public function test_public_user_view_hides_adjustment_when_disabled_or_without_permission(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', false);
        $this->actingAs($this->superAdmin(), 'admin');
        $user = User::factory()->create();
        $action = TestAction::make('adjust')->schemaComponent('shopBalance', 'infolist');

        $disabledPage = Livewire::test(ViewPublicUser::class, ['record' => $user->getRouteKey()]);
        $disabledPage->assertDontSee('Available points');
        $disabledPage->assertActionDoesNotExist($action);

        config()->set('item-shop.enabled', true);
        $viewer = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'shop-order-viewer', 'name' => 'Shop order viewer']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::PublicUsersView->value,
            AdminPermissionKey::ShopOrdersView->value,
        ])->pluck('id'));
        $viewer->roles()->attach($role);
        $this->actingAs($viewer, 'admin');

        $viewerPage = Livewire::test(ViewPublicUser::class, ['record' => $user->getRouteKey()]);
        $viewerPage->assertSee('Available points');
        $viewerPage->assertActionDoesNotExist($action);

        $this->assertDatabaseMissing('shop_wallets', ['user_id' => $user->id]);
    }

    public function test_product_dialogs_append_blank_positions_and_grid_sorts_by_position(): void
    {
        $this->withoutVite();
        config()->set('item-shop.enabled', true);
        $this->actingAs($this->superAdmin(), 'admin');
        $first = $this->createProduct(['name' => 'Zebra Potions', 'state' => 'disabled']);
        $second = $this->createProduct(['sku' => 'elixirs', 'name' => 'Apple Elixirs']);
        $pinned = $this->createProduct(['sku' => 'starter-kit', 'name' => 'Starter Kit', 'sort_order' => 5]);

        $this->assertSame(10, $first->sort_order);
        $this->assertSame(20, $second->sort_order);
        $this->assertSame(5, $pinned->sort_order);

        $page = Livewire::test(ListShopProducts::class);
        $page->assertCanSeeTableRecords([$pinned, $first, $second], inOrder: true);
        $edit = TestAction::make('edit')->table($pinned);
        $page->callAction($edit, data: ['sort_order' => null])->assertHasNoErrors();

        $this->assertSame(30, $pinned->refresh()->sort_order);
        $page->assertCanSeeTableRecords([$first, $second, $pinned], inOrder: true);
        $page->callAction($edit, data: ['sort_order' => -5])->assertHasActionErrors(['sort_order']);
    }

    public function test_catalog_archive_moves_a_product_its_quantity_action_id_and_image(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        Storage::fake('local');
        $path = 'item-shop/images/potion.png';
        Storage::disk('local')->put($path, (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aL1sAAAAASUVORK5CYII=',
        ));
        $product = $this->createProduct(['sort_order' => 42]);
        $definition = $product->definition;
        $definition['items'][0]['image'] = $path;
        $product->update(['definition' => $definition]);

        $archive = app(ShopCatalogArchive::class);
        $zipPath = $archive->export([$product]);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($zipPath));
            $this->assertNotFalse($zip->locateName('catalog.json'));
            $zip->close();
            $this->assertSame(['create' => [], 'update' => ['potions']], $archive->preview($zipPath));
            $product->delete();
            $this->assertSame(['create' => ['potions'], 'update' => []], $archive->preview($zipPath));
            $archive->import($admin, $zipPath);
            $imported = ShopProduct::query()->sole();
            $this->assertSame(42, $imported->sort_order);
            $item = $imported->definition['items'][0];
            $this->assertSame(100, $item['count']);
            $this->assertSame('400', $item['action_id']);
            Storage::disk('local')->assertExists($item['image']);
        } finally {
            unlink($zipPath);
        }
    }

    /** @param array<string, mixed> $overrides */
    private function createShopOrder(User $buyer, array $overrides = []): ShopOrder
    {
        return $buyer->shopOrders()->create([
            'id' => (string) Str::ulid(),
            'checkout_key' => (string) Str::uuid(),
            'server_key' => 'primary',
            'driver_key' => 'test',
            'driver_profile' => 'test',
            'account_id' => '9',
            'locale' => 'en',
            'points' => 80,
            'state' => ShopOrderState::Pending,
            ...$overrides,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function createProduct(array $overrides = []): ShopProduct
    {
        $restoreRepeater = Repeater::fake();
        try {
            Livewire::test(ListShopProducts::class)->callAction('create', data: [
                'sku' => 'potions',
                'type' => 'item',
                'name' => 'Great potion',
                'state' => 'paused',
                'price' => 40,
                'description' => 'A supply of potions.',
                'definition' => ['items' => [
                    ['id' => 711, 'name' => 'Potion', 'count' => 100, 'action_id' => '400'],
                ]],
                ...$overrides,
            ])->assertHasNoErrors();
        } finally {
            $restoreRepeater();
        }

        return ShopProduct::query()->where('sku', $overrides['sku'] ?? 'potions')->sole();
    }

    private function superAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = AdminUser::factory()->create();
        $role = AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->sole();
        $admin->roles()->attach($role);

        return $admin;
    }
}
