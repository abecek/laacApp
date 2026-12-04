<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\Contracts\GameBridgeResultConsumerInterface;
use App\Application\GameBridge\GameBridgeConsumers;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Admin\RequireGuildRename;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\GuildCharacterReservations;
use App\Application\GameGuild\Lifecycle\GuildLifecycleGuard;
use App\Application\GameGuild\Membership\RequestGuildMemberChange;
use App\Application\GameGuild\Naming\RequestGuildRename;
use App\Application\GameGuild\Notifications\GuildNameChangeRequiredNotification;
use App\Application\GameGuild\Recruitment\RequestGuildAdmission;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildMemberAction;
use App\Livewire\Public\GameGuild\GuildManagement;
use App\Livewire\Public\GameGuild\GuildMemberChangeForm;
use App\Livewire\Public\GameGuild\GuildMembers;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildMemberOperation;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private FakeGameBridgeTransport $bridge;

    private User $owner;

    private GameGuild $guild;

    /** @var array<int, GameCharacter> */
    private array $characters = [];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-bridge.enabled' => true, 'game-driver.driver' => 'guild-test',
            'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        $this->driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        $this->driver->characterRoles = ['42' => 'leader', '43' => 'member'];
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData([
            'guilds' => [['external_id' => '1', 'name' => 'Knights', 'leader_id' => '42', 'creationdata' => 1000]],
            'ranks' => array_map(fn (int $level): array => ['external_id' => (string) $level,
                'guild_id' => '1', 'name' => 'Rank '.$level, 'level' => $level], [1, 2, 3]),
            'memberships' => array_map(fn (string $id): array => ['external_id' => $id, 'character_id' => $id,
                'guild_id' => '1', 'rank_id' => $id === '42' ? '3' : '1', 'nick' => ''], ['42', '43', '99']),
            'invites' => [],
        ]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->owner = User::factory()->create();
        $this->owner->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        foreach (['42', '43', '99'] as $id) {
            $this->characters[$id] = GameCharacter::query()->create(['server_key' => 'primary',
                'driver_key' => 'guild-test', 'driver_profile' => 'test', 'external_character_id' => $id,
                'external_account_id' => $id === '99' ? '200' : '100', 'name' => 'Knight '.$id,
                'name_normalized' => 'knight '.$id, 'level' => 25, 'experience' => '4200', 'vocation_key' => '4',
                'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
        }
    }

    public function test_forced_guild_rename_blocks_mutations_until_confirmed_and_bypasses_cooldown(): void
    {
        config()->set(['game-guilds.rename_enabled' => true, 'game-guilds.write_backend' => 'bridge']);
        Notification::fake();
        $this->bridge->additionalOperations = [RequestGuildRename::OPERATION];
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $rename = app(RequestGuildRename::class);
        $first = $rename->request($this->owner, $this->guild, 'Golden Knights');
        $this->bridge->states[$first->id] = 'applied';
        $this->bridge->resultCodes[$first->id] = 'renamed';
        app(ReconcileGameBridgeOperation::class)->run($first);

        Notification::assertNothingSent();
        config()->set('game-guilds.name_strike_mail_enabled', true);
        app(RequireGuildRename::class)->apply(
            $admin,
            $this->guild->refresh(),
            'Choose a guild name without the reserved term.',
            'Internal guild moderation note',
        );
        Notification::assertSentTo(
            $this->owner,
            GuildNameChangeRequiredNotification::class,
            fn (GuildNameChangeRequiredNotification $notice): bool => in_array(
                'Reason: Choose a guild name without the reserved term.',
                $notice->toMail($this->owner)->introLines,
                true,
            ),
        );
        $this->assertDatabaseHas('guild_activity_outbox', [
            'event_key' => $this->guild->id.':name-change-required:'.$this->guild->refresh()->name_hold_operation_id,
        ]);
        $this->actingAs($this->owner, 'web');
        Livewire::test(GuildManagement::class, ['guildId' => $this->guild->id])
            ->assertSee('Reason:')->assertSee('Choose a guild name without the reserved term.')
            ->assertDontSee('Internal guild moderation note')
            ->set('newGuildName', 'Name !!!')
            ->call('renameGuild')->assertHasErrors('newGuildName');
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertNotNull($this->guild->refresh()->name_hold_operation_id);
        try {
            app(GuildLifecycleGuard::class)->mutable($this->guild, 'leave');
            $this->fail('A held guild cannot change membership.');
        } catch (GuildActionRejectedException $exception) {
            $this->assertStringContainsString('must change its name', $exception->getMessage());
        }

        $forced = $rename->request($this->owner, $this->guild, 'Silver Knights');
        $this->assertNotNull($this->guild->refresh()->name_hold_operation_id);
        $this->bridge->states[$forced->id] = 'applied';
        $this->bridge->resultCodes[$forced->id] = 'renamed';
        app(ReconcileGameBridgeOperation::class)->run($forced);
        $this->assertNull($this->guild->refresh()->name_hold_operation_id);
        $this->assertSame('Silver Knights', $this->guild->name);
        $this->assertDatabaseHas('guild_activity_outbox', ['event_key' => $this->guild->id.':renamed:'.$forced->id]);
        Livewire::test(GuildManagement::class, ['guildId' => $this->guild->id])
            ->assertSee('Silver Knights')->assertDontSee('Choose a guild name without the reserved term.');
    }

    public function test_non_leader_sees_localized_guild_management_forbidden_page(): void
    {
        config()->set('app.debug', false);
        $this->driver->role = 'member';
        $id = $this->guild->id;

        $this->actingAs($this->owner, 'web')->get('/pl/account/guilds/'.$id.'/manage')
            ->assertForbidden()->assertSee('Tylko aktualny lider może zarządzać gildią.')
            ->assertSee('href="'.public_route('home', locale: 'pl').'"', false);
    }

    public function test_guild_rename_publishes_only_after_confirmation_and_counts_towards_cooldown(): void
    {
        config()->set(['game-guilds.rename_enabled' => true, 'game-guilds.write_backend' => 'bridge']);
        $this->bridge->additionalOperations = [RequestGuildRename::OPERATION];
        $rename = app(RequestGuildRename::class);
        $command = $rename->request($this->owner, $this->guild, 'Golden Knights');
        $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('1', $payload['guild_id']);
        $this->assertSame('42', $payload['leader_id']);
        $this->assertSame('Knights', $this->guild->refresh()->name);

        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'renamed';
        app(ReconcileGameBridgeOperation::class)->run($command);

        $this->assertSame('Golden Knights', $this->guild->refresh()->name);
        $this->assertSame('confirmed', GuildOperation::query()->where('action', 'rename')->sole()->state);
        $this->assertNotNull($command->refresh()->finalized_at);
        $this->expectException(GuildActionRejectedException::class);
        $this->expectExceptionMessage('The next guild rename is available');
        $rename->request($this->owner, $this->guild, 'Silver Knights');
    }

    public function test_runtime_member_action_uses_v2_and_waits_for_engine_acknowledgement(): void
    {
        config()->set('game-guilds.write_backend', 'bridge');
        $this->request();
        $operation = GameBridgeOperation::query()->sole();
        $this->assertSame('guild.kick.v2', $operation->operation);
        $this->bridge->resultCodes[$operation->id] = 'runtime_pending';
        $this->bridge->resultData[$operation->id] = ['guild_committed' => 1, 'runtime' => 'pending'];
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertNull($operation->refresh()->finalized_at);
        $this->assertDatabaseCount('guild_character_reservations', 1);
    }

    public function test_kick_reserves_one_target_and_duplicate_requests_cannot_create_a_second_command(): void
    {
        $this->request();
        $this->assertDatabaseCount('guild_character_reservations', 1);
        $this->assertDatabaseCount('guild_member_operations', 1);
        $this->assertSame(1, $this->bridge->sends);
        try {
            $this->request();
            $this->fail('Competing operation was accepted.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('game_bridge_operations', 1);
        }
    }

    public function test_regular_alt_cannot_borrow_the_owners_leader_role(): void
    {
        $this->expectException(AuthorizationException::class);
        app(RequestGuildMemberChange::class)->request($this->owner, $this->guild->id, $this->characters['99']->id,
            GuildMemberAction::Kick, $this->characters['43']->id);
    }

    public function test_regular_own_character_can_leave_but_leader_cannot_leave(): void
    {
        app(RequestGuildMemberChange::class)->request($this->owner, $this->guild->id, $this->characters['43']->id,
            GuildMemberAction::Leave, null);
        $payload = json_decode(GameBridgeOperation::query()->sole()->payload, true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('43', $payload['actor_id']);
        $this->expectException(AuthorizationException::class);
        app(RequestGuildMemberChange::class)->request($this->owner, $this->guild->id, $this->characters['42']->id,
            GuildMemberAction::Leave, null);
    }

    public function test_pending_deletion_rejects_the_operation_before_source_delivery(): void
    {
        $this->characters['99']->forceFill(['deletion_pending' => true])->save();
        try {
            $this->request();
            $this->fail('Deleting target was accepted.');
        } catch (GuildActionRejectedException) {
            $this->assertSame(0, $this->bridge->sends);
            $this->assertDatabaseCount('game_bridge_operations', 0);
        }
    }

    public function test_source_success_refreshes_and_finalizes_once_without_replaying_the_removal(): void
    {
        $this->request();
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->removedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        app(ReconcileGameBridgeOperation::class)->run($operation->refresh());
        $this->assertSame('completed', GuildMemberOperation::query()->sole()->state);
        $this->assertDatabaseCount('guild_character_reservations', 0);
        $this->assertSame(1, GuildOperation::query()->where('action', 'guild_member_kick_completed')->count());
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_refresh_failure_retains_success_and_reservation_until_refresh_only_retry(): void
    {
        $this->request();
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->driver->fail = true;
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('applied', $operation->refresh()->state);
        $this->assertNull($operation->finalized_at);
        $this->assertDatabaseCount('guild_character_reservations', 1);
        $this->driver->fail = false;
        $this->removedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertNotNull($operation->refresh()->finalized_at);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_online_rejection_releases_reservation_but_does_not_retry_automatically(): void
    {
        $this->request();
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'rejected';
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('rejected', GuildMemberOperation::query()->sole()->state);
        $this->assertSame('character_online', GuildMemberOperation::query()->sole()->result_code);
        $this->assertDatabaseCount('guild_character_reservations', 0);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_modal_requires_confirmation_and_an_individually_authorized_actor(): void
    {
        $this->actingAs($this->owner);
        $form = Livewire::test(GuildMemberChangeForm::class)
            ->call('open', $this->guild->id, $this->characters['99']->id, 'kick')
            ->assertSee('Knight 99')->assertSee('Knight 42')
            ->assertSee('Confirm')->assertSee('Close')->assertDontSee('laac-state-danger', false);
        $form->call('submit')->assertHasErrors(['confirmed', 'actorId'])->assertSee('laac-state-danger', false);
        $form->set('confirmed', true)->set('actorId', $this->characters['43']->id)->call('submit')->assertForbidden();
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $form = Livewire::test(GuildMemberChangeForm::class)
            ->call('open', $this->guild->id, $this->characters['99']->id, 'kick');
        $form->set('confirmed', true)->set('actorId', $this->characters['42']->id)->call('submit')
            ->assertHasNoErrors()->assertSee('Guild operation requested.');
        $this->assertDatabaseCount('game_bridge_operations', 1);
    }

    public function test_roster_is_private_and_redirects_after_access_loss(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])->assertSee('Knight 99')
            ->assertSee('name="guild-member-actions"', false)
            ->assertSee('<span class="sr-only">Actions</span>', false)
            ->assertSeeInOrder(['Actions for Knight 99', 'Promote to vice-leader', 'Kick member']);
        $this->driver->characterRoles = ['43' => 'member'];
        $form = Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])
            ->assertSee('Knight 43')->assertDontSee('Knight 99');
        $this->driver->characterRoles = [];
        $form->call('$refresh')->assertRedirect(public_route('account.dashboard'));
        Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])->assertForbidden();
    }

    public function test_source_authority_loss_while_modal_is_open_prevents_submission(): void
    {
        $this->actingAs($this->owner);
        $form = Livewire::test(GuildMemberChangeForm::class)
            ->call('open', $this->guild->id, $this->characters['99']->id, 'kick')
            ->set('confirmed', true)->set('actorId', $this->characters['42']->id);
        $this->driver->characterRoles = ['43' => 'member'];
        $form->call('submit')->assertForbidden();
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_promote_and_demote_confirm_the_exact_rank_in_the_refreshed_projection(): void
    {
        $this->freezeTime();
        $this->actingAs($this->owner);
        foreach ([[GuildMemberAction::Promote, '2'], [GuildMemberAction::Demote, '1']] as [$action, $rank]) {
            app(RequestGuildMemberChange::class)->request($this->owner, $this->guild->id,
                $this->characters['99']->id, $action, $this->characters['42']->id);
            $operation = GameBridgeOperation::query()->latest('id')->firstOrFail();
            $this->bridge->states[$operation->id] = 'applied';
            $this->bridge->resultData[$operation->id] = ['rank_id' => $rank];
            $datasets = $this->driver->guilds->datasets;
            foreach ($datasets['memberships'] as &$member) {
                if ($member['character_id'] === '99') {
                    $member['rank_id'] = $rank;
                }
            }
            unset($member);
            $this->driver->guilds = new GameGuildSnapshotData($datasets);
            app(ReconcileGameBridgeOperation::class)->run($operation);
            $this->assertNotNull($operation->refresh()->finalized_at);
            $this->assertDatabaseCount('guild_character_reservations', 0);
            Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])->assertSee('Guild rank changed.');
            $this->travel(6)->minutes();
            Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])
                ->assertDontSee('Guild rank changed.')->call('$refresh')->assertDontSee('Guild rank changed.');
        }
        $this->assertSame(2, $this->bridge->sends);
    }

    public function test_old_unresolved_member_operation_keeps_its_pending_indicator(): void
    {
        app(RequestGuildMemberChange::class)->request($this->owner, $this->guild->id,
            $this->characters['99']->id, GuildMemberAction::Promote, $this->characters['42']->id);
        GuildMemberOperation::query()->update(['updated_at' => now()->subDay()]);
        $this->actingAs($this->owner);
        Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])
            ->assertSee('Guild operation in progress.')->assertDontSee('Guild rank changed.');
    }

    #[DataProvider('admissionReservationStates')]
    public function test_existing_join_intent_blocks_member_changes_without_creating_a_second_command(
        bool $hasReservation,
    ): void {
        $membership = GameGuildMembership::query()->where('character_id', '99')->sole();
        $membership->update(['source_missing_at' => now()]);
        $recipient = User::factory()->create();
        $recipient->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '200', 'status' => 'active']);
        $request = GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id, 'character_id' => '99',
            'kind' => 'invitation', 'state' => 'pending', 'expires_at' => now()->addDay()]);
        app(RequestGuildAdmission::class)->request($recipient, $request);
        $operation = GameBridgeOperation::query()->sole();
        if (! $hasReservation) {
            app(GuildCharacterReservations::class)->release($operation->id);
        }
        // The projection can observe membership before the pending bridge result is finalized.
        $membership->update(['source_missing_at' => null]);
        $this->bridge->states[$operation->id] = 'applied';
        $this->actingAs($this->owner);
        Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])
            ->assertSee('Guild operation in progress.')->assertDontSee('Actions for Knight 99')
            ->assertSee('Actions for Knight 43');
        $this->assertNull($operation->refresh()->finalized_at);
        $this->assertSame(1, $this->bridge->sends);
        try {
            $this->request();
            $this->fail('A concurrent member operation bypassed a pending admission.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('game_bridge_operations', 1);
            $this->assertDatabaseCount('guild_character_reservations', $hasReservation ? 1 : 0);
        }
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertNotNull($operation->refresh()->finalized_at);
        Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id])
            ->assertDontSee('Guild operation in progress.')->assertSee('Actions for Knight 99');
        $this->assertDatabaseCount('guild_character_reservations', 0);
    }

    /** @return array<string, array{bool}> */
    public static function admissionReservationStates(): array
    {
        return ['reserved admission' => [true], 'processing admission without reservation' => [false]];
    }

    #[DataProvider('reservationScopes')]
    public function test_roster_respects_all_operation_reservations_only_in_the_current_scope(
        string $field,
        string $value,
        bool $blocked,
    ): void {
        $scope = ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test'];
        $scope[$field] = $value;
        $operation = GameBridgeOperation::query()->create([...$scope, 'id' => (string) Str::ulid(),
            'operation' => 'guild.leadership.v2', 'payload' => '{}', 'payload_hash' => hash('sha256', '{}'),
            'expires_at' => time() - 3600]);
        DB::connection('app')->table('guild_character_reservations')->insert([
            ...$scope, 'character_id' => '99', 'bridge_operation_id' => $operation->id,
        ]);
        $this->actingAs($this->owner);
        $listing = Livewire::test(GuildMembers::class, ['guildId' => $this->guild->id]);
        if ($blocked) {
            $listing->assertSee('Guild operation in progress.')->assertDontSee('Actions for Knight 99');
        } else {
            $listing->assertDontSee('Guild operation in progress.')->assertSee('Actions for Knight 99');
        }
        $listing->assertSee('Actions for Knight 43');
        $this->assertDatabaseCount('guild_character_reservations', 1);
        $this->assertNull($operation->refresh()->finalized_at);
        $this->assertSame(0, $this->bridge->sends);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function reservationScopes(): array
    {
        return ['current scope' => ['server_key', 'primary', true],
            'another server' => ['server_key', 'secondary', false],
            'another driver' => ['driver_key', 'other-driver', false],
            'another profile' => ['driver_profile', 'other-profile', false]];
    }

    public function test_losing_reconciler_does_not_overwrite_a_concurrently_finalized_operations_diagnostics(): void
    {
        $consumer = new class implements GameBridgeResultConsumerInterface
        {
            /** @throws RuntimeException Simulate a failing worker after another worker has finalized the intent. */
            public function consume(GameBridgeOperation $operation): void
            {
                GameBridgeOperation::query()->whereKey($operation->id)->update(['finalized_at' => now()]);
                throw new RuntimeException('Injected losing worker.');
            }
        };
        app()->instance($consumer::class, $consumer);
        app(GameBridgeConsumers::class)->register('test.member.race.v1', $consumer::class);
        $operation = GameBridgeOperation::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'id' => (string) Str::ulid(), 'operation' => 'test.member.race.v1',
            'payload' => '{}', 'payload_hash' => hash('sha256', '{}'),
            'expires_at' => time() + 120, 'state' => 'applied']);
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertNotNull($operation->refresh()->finalized_at);
        $this->assertNull($operation->last_error);
    }

    private function request(): void
    {
        app(RequestGuildMemberChange::class)->request($this->owner, $this->guild->id, $this->characters['99']->id,
            GuildMemberAction::Kick, $this->characters['42']->id);
    }

    private function removedSnapshot(): void
    {
        $datasets = $this->driver->guilds->datasets;
        $datasets['memberships'] = array_values(array_filter($datasets['memberships'],
            fn (array $row): bool => $row['character_id'] !== '99'));
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
    }
}
