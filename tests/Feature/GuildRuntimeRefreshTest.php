<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Admin\TestGuildRuntimeRefresh;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Resources\GameGuilds\Pages\ViewGameGuild;
use App\Livewire\Admin\GuildRuntimeRefresh;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildRuntimeRefreshTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBridgeTransport $bridge;

    private GameGuild $guild;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config()->set(['game-bridge.enabled' => true, 'game-driver.driver' => 'guild-test',
            'game-driver.profile' => 'test']);
        $driver = new FakeGuildDriver;
        $driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $this->guild = GameGuild::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_id' => '42', 'source_created_at' => 12345, 'data' => [],
            'last_sync_run_id' => 1, 'observed_at' => now(), 'name' => 'Test Guild',
            'name_normalized' => 'test guild', 'leader_id' => '99']);
        $this->actingAs($this->superAdmin(), 'admin');
    }

    public function test_explicit_refresh_deduplicates_and_finalizes_only_after_engine_confirmation(): void
    {
        $page = Livewire::test(GuildRuntimeRefresh::class, ['guildId' => $this->guild->id]);
        $this->assertSame(0, $this->bridge->sends);
        $page->call('start')->assertSet('state', 'pending');
        $command = GameBridgeOperation::query()->sole();
        $this->assertSame('guild.refresh.v1', $command->operation);
        $this->assertSame('42', json_decode($command->payload, true)['guild_id']);
        $this->assertNull($command->finalized_at);
        $this->assertSame($command->id, app(TestGuildRuntimeRefresh::class)->start($this->guild->id));
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'refreshed';
        $page->call('refreshResult')->assertSet('state', 'success')->assertSee('TFS confirmed');
        $this->assertNotNull($command->refresh()->finalized_at);
        $this->assertDatabaseCount('guild_operations', 0);
        $this->assertDatabaseCount('guild_member_operations', 0);
        $this->assertSame('99', $this->guild->refresh()->leader_id);
    }

    public function test_missing_capability_or_stale_heartbeat_never_creates_a_command(): void
    {
        $this->bridge->unsupportedOperations = ['guild.refresh.v1'];
        Livewire::test(GuildRuntimeRefresh::class, ['guildId' => $this->guild->id])
            ->call('start')->assertSet('state', 'error');
        $this->bridge->unsupportedOperations = [];
        $this->bridge->stale = true;
        Livewire::test(GuildRuntimeRefresh::class, ['guildId' => $this->guild->id])
            ->call('start')->assertSet('state', 'error');
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->assertSame(0, $this->bridge->sends);
    }

    public function test_non_super_admin_cannot_bypass_the_application_authorization(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $this->expectException(AuthorizationException::class);
        app(TestGuildRuntimeRefresh::class)->start($this->guild->id);
    }

    public function test_foreign_administrator_cannot_poll_the_command(): void
    {
        $commandId = app(TestGuildRuntimeRefresh::class)->start($this->guild->id);
        $this->actingAs($this->superAdmin(), 'admin');
        $this->expectException(ModelNotFoundException::class);
        app(TestGuildRuntimeRefresh::class)->result($this->guild->id, $commandId);
    }

    public function test_source_rejection_and_timeout_do_not_claim_success(): void
    {
        $page = Livewire::test(GuildRuntimeRefresh::class, ['guildId' => $this->guild->id])->call('start');
        $command = GameBridgeOperation::query()->sole();
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'guild_changed';
        $page->call('refreshResult')->assertSet('state', 'error')->assertSee('guild_changed');
        $page->call('start');
        $next = GameBridgeOperation::query()->latest('created_at')->orderByDesc('id')->firstOrFail();
        $next->update(['expires_at' => time() - 1]);
        // Keep the fake immutable source envelope consistent with the simulated deadline.
        $this->bridge->commands = [];
        $page->call('refreshResult')->assertSet('state', 'timeout');
        $this->assertNull($next->refresh()->finalized_at);
        $this->assertSame($next->id, app(TestGuildRuntimeRefresh::class)->start($this->guild->id));
        $this->assertDatabaseCount('game_bridge_operations', 2);
    }

    public function test_diagnostic_rate_limit_is_enforced_even_for_super_admin(): void
    {
        foreach (range(1, 5) as $attempt) {
            app(TestGuildRuntimeRefresh::class)->start($this->guild->id);
        }
        $this->expectException(GameBridgeException::class);
        app(TestGuildRuntimeRefresh::class)->start($this->guild->id);
    }

    public function test_header_modal_is_visible_without_automatically_sending_commands(): void
    {
        Livewire::test(ViewGameGuild::class, ['record' => $this->guild->id])
            ->assertActionVisible('refreshGuildRuntime')->mountAction('refreshGuildRuntime')
            ->assertSee('Refresh in TFS');
        $this->assertSame(0, $this->bridge->sends);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    private function superAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));

        return $admin;
    }
}
