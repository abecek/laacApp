<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameCharacter\Admin\ReadAdminCharacterKickResult;
use App\Application\GameCharacter\Moderation\ApplySecurityReportHold;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Application\GameCharacter\Moderation\RequestCharacterTeleport;
use App\Application\GameCharacter\Moderation\RequestGameCharacterKick;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Resources\GameCharacterOperations\Pages\ListGameCharacterOperations;
use App\Filament\Resources\GameCharacters\Pages\ListGameCharacters;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharacterOperationsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharactersRelationManager;
use App\Livewire\Admin\CharacterKickFeedback;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Database\Seeders\AdminPermissionSeeder;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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

    public function test_confirmed_character_strike_limits_the_portal_until_the_source_rename_is_confirmed(): void
    {
        config()->set([
            'game-bridge.character_name_strike_enabled' => true,
            'game-bridge.kick_on_name_strike' => false,
        ]);
        $this->bridge->additionalOperations = [CharacterAccessHolds::RESTRICT, CharacterAccessHolds::RENAME];
        $admin = $this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersRequireRename]);
        $this->actingAs($admin, 'admin');
        Livewire::test(ListGameCharacters::class)
            ->callTableAction('requireCharacterNameChange', $this->character, data: ['reason' => 'Choose a name without a title.', 'audit_reason' => 'Internal moderation note']);

        $restrict = GameBridgeOperation::query()->sole();
        $this->assertSame(CharacterAccessHolds::RESTRICT, $restrict->operation);
        $payload = json_decode($restrict->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($payload['kick_on_restriction']);

        // Receipt processing may run in a scheduler process that still has the previous configuration.
        config()->set('game-bridge.kick_on_name_strike', true);
        $this->bridge->states[$restrict->id] = 'applied';
        $this->bridge->resultCodes[$restrict->id] = 'restricted';
        app(ReconcileGameBridgeOperation::class)->run($restrict);
        $this->assertNotNull($restrict->refresh()->finalized_at);
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertDatabaseCount('game_character_kick_operations', 0);

        $this->actingAs($this->user, 'web')->get('/account/profile')->assertRedirectContains('/account/character-name');
        $this->get('/account/character-name')->assertOk()->assertSee('Test Knight')
            ->assertSee('Choose a name without a title.')->assertDontSee('Internal moderation note');
        $renameUrl = '/account/character-name/'.$payload['restriction_id'];
        $this->from('/account/character-name')->post($renameUrl, ['name' => 'OnLiNe'])
            ->assertSessionHasErrors(['name' => 'This character name is reserved.']);
        $this->post($renameUrl, ['name' => 'Sir  Knight'])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->post($renameUrl, ['name' => 'Silver Knight'])
            ->assertRedirectContains('/account');
        $rename = GameBridgeOperation::query()->where('operation', CharacterAccessHolds::RENAME)->sole();
        $this->bridge->states[$rename->id] = 'applied';
        $this->bridge->resultCodes[$rename->id] = 'renamed';
        app(ReconcileGameBridgeOperation::class)->run($rename);
        $this->assertSame('Silver Knight', $this->character->refresh()->name);
        $this->assertNull(app(CharacterAccessHolds::class)->getWebRestriction($this->user));
        $this->get('/pl/account/character-name')->assertForbidden()
            ->assertSee('Żadna z Twoich postaci nie wymaga teraz zmiany nazwy.')
            ->assertSee('Przejdź na stronę główną')
            ->assertSee('href="'.public_route('home', locale: 'pl').'"', false);
    }

    public function test_moderation_dialogs_explain_the_disabled_bridge_before_confirmation(): void
    {
        config()->set(['game-bridge.enabled' => false, 'game-bridge.character_teleport_enabled' => true,
            'game-bridge.character_name_strike_enabled' => true]);
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersKick,
            AdminPermissionKey::GameCharactersTeleport, AdminPermissionKey::GameCharactersRequireRename]), 'admin');
        foreach (['kickFromGame', 'teleportToTemple', 'requireCharacterNameChange'] as $name) {
            Livewire::test(ListGameCharacters::class)->assertTableActionVisible($name, $this->character)
                ->assertTableActionExists($name, fn (Action $action): bool => $action->getModalDescription()
                    === 'This action requires Game Bridge. Enable it before continuing.', $this->character);
        }
        Livewire::test(ListGameCharacters::class)->callTableAction('teleportToTemple', $this->character)
            ->assertNotified('Game bridge is disabled.');
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_character_journal_includes_global_teleport_and_scopes_history_to_the_account(): void
    {
        config()->set([
            'game-bridge.character_teleport_enabled' => true,
            'game-bridge.character_name_strike_enabled' => true,
            'game-bridge.kick_on_name_strike' => false,
        ]);
        $this->bridge->additionalOperations = [
            RequestCharacterTeleport::OPERATION, CharacterAccessHolds::RESTRICT, CharacterAccessHolds::RENAME,
        ];
        $admin = $this->admin([
            AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::GameCharactersTeleport,
            AdminPermissionKey::GameCharactersKick,
            AdminPermissionKey::GameCharactersRequireRename,
            AdminPermissionKey::GameCharactersOperationsView,
        ]);
        $this->actingAs($admin, 'admin');
        $teleport = app(RequestCharacterTeleport::class)->request($admin, null, $this->character);
        $kick = app(RequestGameCharacterKick::class)->request(
            $admin,
            $this->user,
            $this->character,
            'Remove stuck session',
        );
        app(CharacterAccessHolds::class)->strike(
            $admin,
            $this->user,
            $this->character,
            'Rename reason for player',
            'Internal name policy case',
        );
        $strike = GameBridgeOperation::query()->where('operation', CharacterAccessHolds::RESTRICT)->sole();

        $journal = Livewire::test(ListGameCharacterOperations::class);
        $journal->assertCanSeeTableRecords([$teleport, $strike, $kick])
            ->assertSee('Teleport to temple')->assertSee('Require name change')->assertSee('Internal name policy case')
            ->assertSee('Kick from game')->assertSee('Remove stuck session');
        $journal->searchTable('Test Knight')->assertCanSeeTableRecords([$teleport, $strike, $kick]);
        $journal->searchTable('No matching character')->assertCanNotSeeTableRecords([$teleport, $strike, $kick]);
        $props = ['ownerRecord' => $this->user, 'pageClass' => ViewPublicUser::class];
        Livewire::test(GameCharacterOperationsRelationManager::class, $props)
            ->assertCanSeeTableRecords([$teleport, $strike, $kick]);
        $props['ownerRecord'] = User::factory()->create();
        Livewire::test(GameCharacterOperationsRelationManager::class, $props)
            ->assertCanNotSeeTableRecords([$teleport, $strike, $kick]);
    }

    public function test_forbidden_view_uses_the_supplied_reason_or_default_message(): void
    {
        $exception = new AccessDeniedHttpException('This action requires approval.');
        $this->view('errors.403', ['exception' => $exception])->assertSee('This action requires approval.')
            ->assertSee('Go to the homepage');
        $this->view('errors.403')->assertSee('You do not have access to this page.')
            ->assertSee('Go to the homepage');
    }

    public function test_enabled_strike_kick_uses_the_original_setting_on_confirmation(): void
    {
        config()->set([
            'game-bridge.character_name_strike_enabled' => true,
            'game-bridge.kick_on_name_strike' => true,
        ]);
        $this->bridge->additionalOperations = [CharacterAccessHolds::RESTRICT, CharacterAccessHolds::RENAME];
        $admin = $this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersRequireRename]);
        app(CharacterAccessHolds::class)->strike($admin, $this->user, $this->character, 'Name moderation');
        $restrict = GameBridgeOperation::query()->sole();

        config()->set('game-bridge.kick_on_name_strike', false);
        $this->bridge->states[$restrict->id] = 'applied';
        $this->bridge->resultCodes[$restrict->id] = 'restricted';
        app(ReconcileGameBridgeOperation::class)->run($restrict);

        $this->assertDatabaseHas('game_character_kick_operations', ['reason' => 'Character name strike']);
    }

    public function test_admin_can_release_a_portal_only_hold_with_the_bridge_disabled(): void
    {
        config()->set(['game-bridge.enabled' => false, 'game-bridge.security_report_hold_enabled' => true]);
        $user = User::factory()->create();
        app(ApplySecurityReportHold::class)->apply($user, 'report:2', 'Verified report');
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::PublicUsersStatusSuspend]),
            'admin');
        Livewire::test(ViewPublicUser::class, ['record' => $user->id])
            ->assertActionExists('releaseSecurityReportHold', fn (Action $action): bool => $action->getModalDescription()
                === 'This hold applies only to the portal and can be released locally.')
            ->callAction('releaseSecurityReportHold');
        $this->assertNull(app(CharacterAccessHolds::class)->getWebRestriction($user));
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_linked_security_hold_requires_a_release_capability(): void
    {
        config()->set('game-bridge.security_report_hold_enabled', true);
        $this->bridge->additionalOperations = [CharacterAccessHolds::RESTRICT];
        app(ApplySecurityReportHold::class)->apply($this->user, 'report:1', 'Verified report');

        $this->assertNull(app(CharacterAccessHolds::class)->getWebRestriction($this->user));
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_security_report_uses_one_account_hold_and_release_retains_independent_status(): void
    {
        config()->set('game-bridge.security_report_hold_enabled', true);
        $this->bridge->additionalOperations = [CharacterAccessHolds::RESTRICT, CharacterAccessHolds::RELEASE];
        $holds = app(CharacterAccessHolds::class);
        $reports = app(ApplySecurityReportHold::class);
        $reports->apply($this->user, 'report:1', 'Verified report');
        $reports->apply($this->user, 'report:1', 'Same report');

        $restrict = GameBridgeOperation::query()->sole();
        $payload = json_decode($restrict->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('42', $payload['account_id']);
        $this->assertNull($payload['character_id']);
        $this->assertSame('security_report', $holds->getWebRestriction($this->user));
        $this->bridge->states[$restrict->id] = 'applied';
        $this->bridge->resultCodes[$restrict->id] = 'restricted';
        app(ReconcileGameBridgeOperation::class)->run($restrict);

        $admin = $this->admin([AdminPermissionKey::PublicUsersView, AdminPermissionKey::PublicUsersStatusSuspend]);
        $this->user->forceFill(['status' => PublicUserStatus::Suspended])->save();
        $this->actingAs($admin, 'admin');
        config()->set('game-bridge.enabled', false);
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])
            ->assertActionExists('releaseSecurityReportHold', fn (Action $action): bool => $action->getModalDescription()
                === 'This action requires Game Bridge. Enable it before continuing.')
            ->callAction('releaseSecurityReportHold')->assertNotified('Game bridge is disabled.');
        $this->assertSame('security_report', $holds->getWebRestriction($this->user));
        $this->assertDatabaseCount('game_bridge_operations', 1);
        config()->set('game-bridge.enabled', true);
        $holds->releaseSecurity($admin, $this->user);
        $release = GameBridgeOperation::query()->where('operation', CharacterAccessHolds::RELEASE)->sole();
        $this->assertSame('security_report', $holds->getWebRestriction($this->user));
        $this->bridge->states[$release->id] = 'applied';
        $this->bridge->resultCodes[$release->id] = 'released';
        app(ReconcileGameBridgeOperation::class)->run($release);
        $this->assertNull($holds->getWebRestriction($this->user));
        $this->assertSame(PublicUserStatus::Suspended, $this->user->refresh()->status);
        $reports->apply($this->user, 'report:1', 'Replay after release');
        $this->assertNull($holds->getWebRestriction($this->user));
        $this->assertDatabaseCount('game_bridge_operations', 2);
    }

    public function test_temple_action_queues_for_an_offline_character_and_finalizes_its_game_receipt(): void
    {
        config()->set('game-bridge.character_teleport_enabled', false);
        $this->bridge->additionalOperations = [RequestCharacterTeleport::OPERATION];
        $this->actingAs($this->admin([
            AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::GameCharactersTeleport,
        ]), 'admin');
        Livewire::test(ListGameCharacters::class)
            ->assertTableActionHidden('teleportToTemple', $this->character);

        config()->set('game-bridge.character_teleport_enabled', true);
        Livewire::test(ListGameCharacters::class)
            ->assertTableActionVisible('teleportToTemple', $this->character)
            ->callTableAction('teleportToTemple', $this->character);

        $command = GameBridgeOperation::query()->sole();
        $this->assertSame(RequestCharacterTeleport::OPERATION, $command->operation);
        $this->assertNull($command->finalized_at);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'teleported_offline';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertNotNull($command->refresh()->finalized_at);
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
