<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\GameCharacter\ReadAdminCharacterKickResult;
use App\Application\GameCharacter\RequestGameCharacterKick;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Resources\GameCharacters\Pages\ListGameCharacters;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharactersRelationManager;
use App\Livewire\Admin\CharacterKickFeedback;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Database\Seeders\AdminPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeGameBanDriver;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\TestCase;

class CharacterKickTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private GameCharacter $character;

    private FakeGameBridgeTransport $bridge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminPermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config()->set(['game-driver.driver' => 'fake-bans', 'game-driver.profile' => 'fake-v1',
            'game-bridge.enabled' => true, 'game-bridge.character_kick_enabled' => true]);
        $source = new FakeGameBanDriver;
        $source->bridge = $this->bridge = new FakeGameBridgeTransport;
        $this->bridge->profile = 'fake-v1';
        app(GameDriverRegistry::class)->register('fake-bans', fn () => $source);
        $this->user = User::factory()->create();
        $source->identity = new GameBanIdentity('42', $this->user->nickname, $this->user->email);
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'fake-bans',
            'driver_profile' => 'fake-v1', 'external_account_id' => '42', 'status' => 'active']);
        $this->character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'fake-bans',
            'driver_profile' => 'fake-v1', 'external_character_id' => '10', 'external_account_id' => '42',
            'name' => 'Test Knight', 'name_normalized' => 'test knight', 'level' => 8, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
    }

    public function test_both_grids_expose_kick_without_the_three_technical_columns(): void
    {
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::GameCharactersKick]), 'admin');
        $page = Livewire::test(GameCharactersRelationManager::class, ['ownerRecord' => $this->user,
            'pageClass' => ViewPublicUser::class])->assertTableActionVisible('kickFromGame', $this->character);
        $page->callTableAction('kickFromGame', $this->character, data: ['reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);
        $this->assertDatabaseCount('game_character_kick_operations', 0);
        $page->unmountTableAction();
        $page->callTableAction('kickFromGame', $this->character, data: ['reason' => 'Stuck character'])
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('game_character_kick_operations',
            ['reason' => 'Stuck character', 'state' => 'pending']);
        $global = Livewire::test(ListGameCharacters::class)
            ->assertTableActionVisible('kickFromGame', $this->character);
        foreach ([$page, $global] as $table) {
            foreach (['latestKick.state', 'latestKick.result_code', 'latestKick.bridge_operation_id'] as $column) {
                $table->assertTableColumnDoesNotExist($column);
            }
        }
    }

    public function test_global_grid_queues_a_kick_and_an_offline_receipt_shows_a_readable_notification(): void
    {
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::GameCharactersKick]), 'admin');
        Livewire::test(ListGameCharacters::class)
            ->callTableAction('kickFromGame', $this->character, data: ['reason' => 'Session check'])
            ->assertHasNoTableActionErrors()->assertDispatched('character-kick-requested');
        $command = GameBridgeOperation::query()->sole();
        $feedback = Livewire::test(CharacterKickFeedback::class)->call('track', $command->id);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'already_offline';
        $feedback->call('refreshResults')->assertNotified('Test Knight is offline. No kick was needed.')
            ->assertSet('pending', []);
        $this->assertDatabaseHas('game_character_kick_operations', ['state' => 'skipped',
            'result_code' => 'already_offline', 'active_character_id' => null]);
        $this->assertDatabaseCount('game_account_ban_operations', 0);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_global_grid_can_target_an_unlinked_character_using_the_verified_source_identity(): void
    {
        $this->user->gameAccountLinks()->delete();
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::GameCharactersKick]), 'admin');
        Livewire::test(ListGameCharacters::class)
            ->assertTableActionVisible('kickFromGame', $this->character)
            ->callTableAction('kickFromGame', $this->character, data: ['reason' => 'Unlinked session'])
            ->assertHasNoTableActionErrors()->assertDispatched('character-kick-requested');
        $this->assertDatabaseHas('game_character_kick_operations',
            ['external_character_id' => '10', 'user_id' => null]);
    }

    public function test_an_empty_laac_online_projection_does_not_override_source_disconnection_confirmation(): void
    {
        $actor = $this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersKick]);
        $this->actingAs($actor, 'admin');
        $command = app(RequestGameCharacterKick::class)
            ->request($actor, null, $this->character, 'Online at source');
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'completed';
        $this->bridge->resultData[$command->id] = ['kicked' => 1];
        Livewire::test(CharacterKickFeedback::class)->call('track', $command->id)
            ->assertNotified('Test Knight was disconnected from the game.')->assertSet('pending', []);
    }

    public function test_unknown_delivery_times_out_without_claiming_offline_or_releasing_the_reservation(): void
    {
        $actor = $this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersKick]);
        $this->actingAs($actor, 'admin');
        $command = app(RequestGameCharacterKick::class)->request($actor, null, $this->character, 'Unknown source');
        $feedback = Livewire::test(CharacterKickFeedback::class)->call('track', $command->id);
        $this->bridge->commands = [];
        $command->update(['expires_at' => time() - 20]);
        $feedback->call('refreshResults')
            ->assertNotified('Test Knight: kick not confirmed. Check the bridge journal.')->assertSet('pending', []);
        $this->assertDatabaseHas('game_character_kick_operations',
            ['state' => 'pending', 'active_character_id' => $this->character->id]);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_feedback_cannot_read_or_reconcile_another_administrators_kick(): void
    {
        $permissions = [AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersKick];
        $actor = $this->admin($permissions);
        $this->actingAs($actor, 'admin');
        $command = app(RequestGameCharacterKick::class)->request($actor, null, $this->character, 'Private intent');
        $this->actingAs($this->admin($permissions), 'admin');
        $this->expectException(ModelNotFoundException::class);
        app(ReadAdminCharacterKickResult::class)->read($command->id);
    }

    public function test_global_moderation_rejects_an_unverifiable_source_account_before_recording_a_command(): void
    {
        $actor = $this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersKick]);
        $this->character->forceFill(['external_account_id' => '999'])->save();
        try {
            app(RequestGameCharacterKick::class)->request($actor, null, $this->character, 'Missing source owner');
            $this->fail('An unverified source identity must not authorize a global kick.');
        } catch (GameBridgeException) {
            $this->assertDatabaseCount('game_character_kick_operations', 0);
            $this->assertDatabaseCount('game_bridge_operations', 0);
        }
    }

    public function test_missing_permission_is_enforced_by_ui_and_application_even_with_a_forged_call(): void
    {
        $actor = $this->admin([AdminPermissionKey::PublicUsersView]);
        $this->actingAs($actor, 'admin');
        Livewire::test(GameCharactersRelationManager::class, ['ownerRecord' => $this->user,
            'pageClass' => ViewPublicUser::class])->assertTableActionHidden('kickFromGame', $this->character);
        Livewire::test(ListGameCharacters::class)->assertTableActionHidden('kickFromGame', $this->character);
        $this->expectException(GameBridgeException::class);
        app(RequestGameCharacterKick::class)->request($actor, $this->user, $this->character, 'Forged request');
    }

    public function test_disabled_feature_and_protected_character_hide_the_control(): void
    {
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::GameCharactersKick]), 'admin');
        config()->set('game-bridge.character_kick_enabled', false);
        Livewire::test(GameCharactersRelationManager::class, ['ownerRecord' => $this->user,
            'pageClass' => ViewPublicUser::class])->assertTableActionHidden('kickFromGame', $this->character);
        config()->set('game-bridge.character_kick_enabled', true);
        $this->character->forceFill(['privileged' => true])->save();
        Livewire::test(GameCharactersRelationManager::class, ['ownerRecord' => $this->user,
            'pageClass' => ViewPublicUser::class])->assertTableActionHidden('kickFromGame', $this->character);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_technical_bridge_permission_does_not_disclose_private_ban_payloads(): void
    {
        $command = GameBridgeOperation::query()->create(['id' => '01M71F1A91SENANTCZ2BSMZCMQ',
            'server_key' => 'primary', 'driver_key' => 'fake-bans', 'driver_profile' => 'fake-v1',
            'operation' => 'account.ban.impose.v1', 'payload' => '{"after":{"reason":"Private reason"}}',
            'payload_hash' => hash('sha256', 'fixture'), 'expires_at' => time() + 120]);
        $this->actingAs($this->admin([AdminPermissionKey::SystemStatusView]), 'admin');
        $this->assertFalse(GameBridgeOperationResource::getEloquentQuery()->whereKey($command->id)->exists());
        $this->actingAs($this->admin([
            AdminPermissionKey::SystemStatusView, AdminPermissionKey::GameBansView]), 'admin');
        $this->assertTrue(GameBridgeOperationResource::getEloquentQuery()->whereKey($command->id)->exists());
    }

    /** @param list<AdminPermissionKey> $permissions */
    private function admin(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'kick-test-'.AdminRole::query()->count(), 'name' => 'Kick tester']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key',
            array_map(fn (AdminPermissionKey $key): string => $key->value, $permissions))->pluck('id'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
