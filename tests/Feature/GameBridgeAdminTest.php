<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\TestGameBridge;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Pages\Sections\GameBridgeStatusSection;
use App\Filament\Pages\SystemStatus;
use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Resources\GameBridgeOperations\Pages\ListGameBridgeOperations;
use App\Livewire\Admin\GameBridgeTest;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GameBridgeAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config()->set(['game-bridge.enabled' => false, 'item-shop.enabled' => false,
            'database.connections.game' => ['driver' => 'invalid']]);
    }

    public function test_journal_is_permission_controlled_and_never_exposes_replay_or_destructive_actions(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $this->assertFalse(GameBridgeOperationResource::canViewAny());
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');
        $operation = GameBridgeOperation::query()->create(['id' => (string) Str::ulid(), 'server_key' => 'primary',
            'driver_key' => 'tfs', 'driver_profile' => 'test', 'operation' => 'guild.join.v1', 'payload' => '{}',
            'payload_hash' => hash('sha256', '{}'), 'expires_at' => time() + 120]);
        $page = Livewire::test(ListGameBridgeOperations::class);
        $page->assertSuccessful();
        $page->assertCanSeeTableRecords([$operation])
            ->assertTableColumnStateSet('payload', '{}', $operation)->assertSee('Copy data')
            ->assertTableActionDoesNotExist('delete')->assertTableActionDoesNotExist('replay');
        $this->assertFalse(GameBridgeOperationResource::canCreate());
        $this->assertFalse(GameBridgeOperationResource::canDelete($operation));
    }

    public function test_normal_system_status_render_does_not_probe_the_source_connection(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        config()->set('game-bridge.enabled', true);
        Livewire::test(SystemStatus::class)->assertSuccessful()->assertSee('Game bridge')->assertSee('Not probed')
            ->assertSee('Check bridge status')->assertSee('Run round-trip test')->assertSee('Bridge: Enabled')
            ->assertDontSee('Test Item Shop connection');
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->assertFalse(app(GameBridgeStatusSection::class)->probe()['ready']);
    }

    public function test_first_status_probe_updates_the_rendered_description_and_later_probes_refresh_it(): void
    {
        $bridge = $this->bridge();
        $this->actingAs($this->superAdmin(), 'admin');
        $page = Livewire::withQueryParams(['status-tab' => 'features::tab'])->test(SystemStatus::class)
            ->assertSee('Not probed; source tables and Lua are required.');
        $this->assertSame(0, $bridge->metricsReads);
        $action = TestAction::make('probeGameBridge')->schemaComponent('gameBridge', 'content');

        $page->callAction($action)->assertSee('Protocol 1; last contact:')
            ->assertDontSee('Not probed; source tables and Lua are required.');
        $this->assertSame(1, $bridge->metricsReads);

        $bridge->stale = true;
        $page->callAction($action)->assertSee('No fresh compatible consumer heartbeat.')
            ->assertDontSee('Protocol 1; last contact:');
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_disabled_bridge_has_a_badge_and_explicit_probe_feedback_without_source_access(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        $page = Livewire::test(SystemStatus::class);
        $page->assertSuccessful()->assertSee('Bridge: Disabled')
            ->assertSee('Game bridge is disabled.')->assertSee('GAME_BRIDGE_ENABLED=true');
        $page->callAction(TestAction::make('probeGameBridge')->schemaComponent('gameBridge', 'content'))
            ->assertSee('No TFS connection was attempted.');
        $result = app(GameBridgeStatusSection::class)->probe();
        $this->assertFalse($result['ready']);
        $this->assertStringContainsString('Game bridge is disabled.', $result['description']);
        $this->assertStringContainsString('No TFS connection was attempted.', $result['description']);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_system_status_groups_prerequisites_and_features_in_priority_order(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        $page = Livewire::test(SystemStatus::class);
        $instance = $page->instance();
        $this->assertInstanceOf(SystemStatus::class, $instance);
        $components = $instance->content(Schema::make($instance))->getComponents();
        $tabs = $components[0];
        $this->assertInstanceOf(Tabs::class, $tabs);
        $groups = [];
        foreach ($tabs->getChildSchema()->getComponents() as $tab) {
            $this->assertInstanceOf(Tab::class, $tab);
            $headings = [];
            foreach ($tab->getChildSchema()->getComponents() as $section) {
                $this->assertInstanceOf(Section::class, $section);
                $headings[] = $section->getHeading();
            }
            $groups[(string) $tab->getLabel()] = $headings;
        }
        $this->assertSame([
            'Infrastructure & security' => ['Application', 'Game database', 'Game driver',
                'Admin two-factor authentication', 'Public-user two-factor authentication',
                'Account recovery', 'Runtime'],
            'Features' => ['Game accounts', 'Game bridge', 'Houses', 'Item Shop'],
        ], $groups);
        $this->assertSame(1, $tabs->getActiveTab());
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_diagnostic_roundtrip_waits_for_lua_and_finalizes_without_game_business_writes(): void
    {
        $bridge = $this->bridge();
        $this->actingAs($this->superAdmin(), 'admin');
        $page = Livewire::test(GameBridgeTest::class)->call('start')->assertSet('state', 'pending');
        $operation = GameBridgeOperation::query()->sole();
        $this->assertSame('bridge.ping.v1', $operation->operation);
        $this->assertSame('{}', $operation->payload);
        $this->assertSame(1, $bridge->sends);
        $page->call('start');
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertSame(1, $bridge->sends);
        $bridge->states[$operation->id] = 'applied';
        $page->call('refreshResult')->assertSet('state', 'success')->assertSee('TFS bridge test passed');
        $this->assertNotNull($operation->refresh()->finalized_at);
        $this->assertDatabaseCount('guild_operations', 0);
        $this->assertDatabaseCount('game_characters', 0);
        $page->call('refreshResult');
        $this->assertSame(1, $bridge->sends);
    }

    public function test_enabled_shop_shows_a_roundtrip_test_and_reports_tfs_delivery_types(): void
    {
        $bridge = $this->bridge();
        $bridge->additionalOperations = ['delivery.parcel.v1', 'delivery.premium.v2'];
        config()->set(['item-shop.enabled' => true, 'item-shop.default_town_id' => 3]);
        $this->actingAs($this->superAdmin(), 'admin');
        Livewire::withQueryParams(['status-tab' => 'features::tab'])->test(SystemStatus::class)
            ->assertSee('Test Item Shop connection');
        $this->assertSame(0, $bridge->sends);

        $page = Livewire::test(GameBridgeTest::class, ['forItemShop' => true])->call('start')
            ->assertSet('state', 'pending');
        $command = GameBridgeOperation::query()->sole();
        $this->assertSame('bridge.ping.v1', $command->operation);
        $bridge->states[$command->id] = 'applied';
        $page->call('refreshResult')->assertSet('state', 'success')
            ->assertSee('Advertised Item Shop delivery types: Item, Bundle, Premium Time.');
        $this->assertDatabaseCount('shop_orders', 0);
        $this->assertDatabaseCount('shop_point_entries', 0);
    }

    public function test_shop_probe_distinguishes_a_working_bridge_from_missing_delivery_support(): void
    {
        $bridge = $this->bridge();
        config()->set('item-shop.enabled', true);
        $this->actingAs($this->superAdmin(), 'admin');
        $page = Livewire::test(GameBridgeTest::class, ['forItemShop' => true])->call('start');
        $bridge->states[GameBridgeOperation::query()->sole()->id] = 'applied';
        $page->call('refreshResult')->assertSet('state', 'warning')
            ->assertSee('no Item Shop delivery operations');

        $bridge->additionalOperations = ['delivery.parcel.v1'];
        config(['item-shop.default_town_id' => null, 'item-shop.use_character_town' => false]);
        $page->call('refreshResult')->assertSet('state', 'warning')
            ->assertSee('Set a default delivery town ID');

        config(['item-shop.use_character_town' => true]);
        $page->call('refreshResult')->assertSet('state', 'warning')
            ->assertSee('Set a default delivery town ID');

        config(['item-shop.default_town_id' => 3]);
        $page->call('refreshResult')->assertSet('state', 'success')
            ->assertDontSee('Set a default delivery town ID');
    }

    public function test_shop_probe_cannot_start_after_the_shop_is_disabled(): void
    {
        $bridge = $this->bridge();
        $this->actingAs($this->superAdmin(), 'admin');
        Livewire::test(GameBridgeTest::class, ['forItemShop' => true])->call('start')->assertForbidden();
        $this->assertSame(0, $bridge->sends);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_disabled_or_stale_bridge_does_not_publish_diagnostic_commands(): void
    {
        $bridge = $this->bridge();
        $this->actingAs($this->superAdmin(), 'admin');
        config()->set('game-bridge.enabled', false);
        Livewire::test(GameBridgeTest::class)->call('start')->assertSet('state', 'error');
        config()->set('game-bridge.enabled', true);
        $bridge->stale = true;
        Livewire::test(GameBridgeTest::class)->call('start')->assertSet('state', 'error');
        $this->assertSame(0, $bridge->sends);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_expired_diagnostic_reports_timeout_without_creating_a_replacement(): void
    {
        $bridge = $this->bridge();
        $this->actingAs($this->superAdmin(), 'admin');
        $page = Livewire::test(GameBridgeTest::class)->call('start');
        GameBridgeOperation::query()->sole()->update(['expires_at' => time() - 1]);
        $page->call('refreshResult')->assertSet('state', 'timeout')->assertSee('No timely TFS acknowledgement');
        $this->assertSame(1, $bridge->sends);
        $this->assertDatabaseCount('game_bridge_operations', 1);
    }

    public function test_unprivileged_admin_cannot_publish_diagnostic_commands(): void
    {
        $bridge = $this->bridge();
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        Livewire::test(GameBridgeTest::class)->call('start')->assertForbidden();
        $this->assertSame(0, $bridge->sends);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_diagnostic_poll_cannot_reconcile_another_operation_type(): void
    {
        $this->bridge();
        $this->actingAs($this->superAdmin(), 'admin');
        $operation = GameBridgeOperation::query()->create(['id' => (string) Str::ulid(), 'server_key' => 'primary',
            'driver_key' => 'guild-test', 'driver_profile' => 'test', 'operation' => 'guild.join.v1', 'payload' => '{}',
            'payload_hash' => hash('sha256', '{}'), 'expires_at' => time() + 120]);
        $this->expectException(ModelNotFoundException::class);
        app(TestGameBridge::class)->result($operation->id);
    }

    public function test_status_reader_cannot_bypass_super_admin_probe_permissions(): void
    {
        $role = AdminRole::query()->create(['key' => 'bridge-observer', 'name' => 'Bridge observer']);
        $role->permissions()->attach(AdminPermission::query()->where('key', AdminPermissionKey::SystemStatusView->value)
            ->valueOrFail('id'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);
        $this->actingAs($admin, 'admin');
        $this->assertTrue(GameBridgeOperationResource::canViewAny());
        $this->expectException(AuthorizationException::class);
        app(GameBridgeStatusSection::class)->probe();
    }

    private function superAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));

        return $admin;
    }

    private function bridge(): FakeGameBridgeTransport
    {
        config()->set(['game-bridge.enabled' => true, 'game-driver.driver' => 'guild-test',
            'game-driver.profile' => 'test']);
        $driver = new FakeGuildDriver;
        $driver->bridge = $bridge = new FakeGameBridgeTransport;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);

        return $bridge;
    }
}
