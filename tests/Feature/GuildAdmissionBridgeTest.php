<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Recruitment\RequestGuildAdmission;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Livewire\Public\GameGuild\AccountGuilds;
use App\Livewire\Public\GameGuild\GuildAdmissionForm;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildAdmissionBridgeTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private FakeGameBridgeTransport $bridge;

    private GameGuild $guild;

    private User $owner;

    private GameCharacter $character;

    private GuildRecruitmentRequest $request;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-bridge.enabled' => true, 'game-driver.driver' => 'guild-test',
            'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        $this->driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->owner = User::factory()->create();
        $this->owner->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->character = GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => '99', 'external_account_id' => '100',
            'name' => 'Invited Knight', 'name_normalized' => 'invited knight', 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
        $this->request = GuildRecruitmentRequest::query()->create(['guild_id' => $this->guild->id,
            'character_id' => '99', 'kind' => 'invitation', 'state' => 'pending',
            'active_key' => $this->guild->id.':99',
            'expires_at' => now()->addWeek()]);
    }

    public function test_acceptance_queues_one_command_and_blocks_cancellation_until_acknowledged(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(AccountGuilds::class)->call('accept', $this->request->id)->assertHasNoErrors()
            ->assertSee('Guild admission requested. Keep the character logged out until confirmation.');
        $this->assertSame('processing', $this->request->refresh()->state);
        $this->assertSame('queued', GameBridgeOperation::query()->sole()->state);
        $this->assertSame(1, $this->bridge->sends);
        try {
            app(ManageGuildRecruitment::class)->decide($this->owner, $this->request, 'cancel');
            $this->fail('A processing admission was cancelled.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('processing', $this->request->refresh()->state);
        }
        Livewire::test(AccountGuilds::class)->call('accept', $this->request->id)->assertHasErrors('request');
        $this->assertDatabaseCount('game_bridge_operations', 1);
    }

    public function test_confirmed_join_refreshes_projection_and_finalizes_only_once(): void
    {
        $this->start();
        $this->guild->update(['recruitment_mode' => 'closed']);
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->joinedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $this->request->refresh()->state);
        $this->assertNotNull($operation->refresh()->finalized_at);
        $this->assertDatabaseHas('game_guild_memberships', ['character_id' => '99', 'guild_id' => '1']);
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame(1, GuildOperation::query()->where('action', 'guild_join_confirmed')->count());
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_reliable_tenure_uses_source_acknowledgement_time_not_request_or_import_time(): void
    {
        $this->start();
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->driver->joinTime = time() - 30;
        $this->joinedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $membership = GameGuildMembership::query()->where('character_id', '99')->sole();
        $this->assertSame($this->driver->joinTime, $membership->joined_at);
        $this->assertSame('bridge_acknowledgement', $membership->joined_provenance);
        $this->assertSame(1000, $membership->joined_guild_birth);
        $this->driver->joinTime += 100;
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame($membership->joined_at, $membership->refresh()->joined_at);
    }

    #[DataProvider('pendingRequestKinds')]
    public function test_closed_recruitment_blocks_old_pending_grants_until_reopened(string $kind): void
    {
        $officer = $this->character->replicate();
        $officer->forceFill(['external_character_id' => '42', 'name' => 'Officer Knight',
            'name_normalized' => 'officer knight'])->save();
        $this->driver->characterRoles = ['42' => 'leader'];
        $this->request->update(['kind' => $kind, 'user_id' => $this->owner->id]);
        // Close via another model instance: the action must inspect the current locked guild, not cached state.
        GameGuild::query()->whereKey($this->guild->id)->update(['recruitment_mode' => 'closed']);
        try {
            app(RequestGuildAdmission::class)->request($this->owner, $this->request, $officer->id);
            $this->fail('An old pending grant bypassed closed recruitment.');
        } catch (GuildActionRejectedException $exception) {
            $this->assertSame('Recruitment is closed.', $exception->getMessage());
        }
        $this->assertSame('pending', $this->request->refresh()->state);
        $this->assertNull($this->request->bridge_operation_id);
        $this->assertNotNull($this->request->active_key);
        $this->assertDatabaseCount('game_bridge_operations', 0);
        $this->assertDatabaseCount('guild_character_reservations', 0);
        $this->assertDatabaseCount('guild_operations', 0);
        $this->assertSame(0, $this->bridge->sends);
        GameGuild::query()->whereKey($this->guild->id)->update(['recruitment_mode' => 'open']);
        app(RequestGuildAdmission::class)->request($this->owner, $this->request, $officer->id);
        $this->assertSame('processing', $this->request->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    /** @return list<array{string}> */
    public static function pendingRequestKinds(): array
    {
        return [['invitation'], ['application']];
    }

    public function test_accepted_request_history_survives_invitation_expiry_and_shows_event_dates(): void
    {
        $created = now()->subDays(10)->startOfMinute();
        $decided = now()->subDays(5)->startOfMinute();
        $this->request->update(['state' => 'accepted', 'active_key' => null, 'created_at' => $created,
            'expires_at' => now()->subDays(3), 'decided_at' => $decided]);
        $this->actingAs($this->owner);
        Livewire::test(AccountGuilds::class)->assertSee('Accepted')->assertSee('Invited on')
            ->assertSee($created->format('Y-m-d H:i'))->assertSee('Decision recorded')
            ->assertSee($decided->format('Y-m-d H:i'));
    }

    public function test_lost_delivery_response_is_reconciled_without_resending_the_source_mutation(): void
    {
        $this->bridge->lostResponse = true;
        $this->start();
        $operation = GameBridgeOperation::query()->sole();
        $this->assertSame('unknown', $operation->state);
        $this->bridge->states[$operation->id] = 'applied';
        $this->joinedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $this->request->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_projection_failure_keeps_source_success_and_retries_only_the_refresh(): void
    {
        $this->start();
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'applied';
        $this->driver->fail = true;
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('applied', $operation->refresh()->state);
        $this->assertNull($operation->finalized_at);
        $this->assertSame('processing', $this->request->refresh()->state);
        $this->driver->fail = false;
        $this->joinedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $this->request->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_source_rejection_restores_pending_request_with_a_visible_safe_reason(): void
    {
        $this->start();
        $operation = GameBridgeOperation::query()->sole();
        $this->bridge->states[$operation->id] = 'rejected';
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('pending', $this->request->refresh()->state);
        $this->assertNull($this->request->bridge_operation_id);
        $this->actingAs($this->owner);
        Livewire::test(AccountGuilds::class)->assertSee('Log out of the game before accepting guild admission.');
    }

    public function test_stale_or_disabled_bridge_never_reserves_the_request(): void
    {
        $this->bridge->stale = true;
        try {
            $this->start();
            $this->fail('A stale consumer accepted a new command.');
        } catch (GameBridgeException) {
            $this->assertDatabaseCount('game_bridge_operations', 0);
            $this->assertSame('pending', $this->request->refresh()->state);
        }
        config()->set('game-bridge.enabled', false);
        $this->expectException(GameBridgeException::class);
        $this->start();
    }

    public function test_account_feedback_belongs_only_to_the_invitation_that_triggered_it(): void
    {
        $guild = $this->guild->replicate();
        $guild->fill(['external_id' => '2', 'name' => 'Other Knights', 'name_normalized' => 'other knights'])->save();
        $other = $this->request->replicate();
        $other->fill(['guild_id' => $guild->id, 'active_key' => $guild->id.':99'])->save();
        $this->bridge->stale = true;
        $this->actingAs($this->owner);
        $form = Livewire::test(AccountGuilds::class)->call('accept', $this->request->id)
            ->assertHasErrors('request')->assertSet('feedbackRequestId', $this->request->id)
            ->assertSee('data-request-feedback="'.$this->request->id.'"', false)
            ->assertDontSee('data-request-feedback="'.$other->id.'"', false)
            ->assertSee('A compatible game bridge is unavailable or its heartbeat is stale.');
        $form->call('accept', $other->id)->assertHasErrors('request')->assertSet('feedbackRequestId', $other->id)
            ->assertSee('data-request-feedback="'.$other->id.'"', false)
            ->assertDontSee('data-request-feedback="'.$this->request->id.'"', false);
        $form->call('cancel', $this->request->id)->assertHasNoErrors()->assertSet('statusMessage', null)
            ->assertSet('feedbackRequestId', $this->request->id);
        $this->assertSame('cancelled', $this->request->refresh()->state);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_another_account_cannot_accept_the_invitation(): void
    {
        $this->expectException(AuthorizationException::class);
        app(RequestGuildAdmission::class)->request(User::factory()->create(), $this->request);
    }

    public function test_officer_approval_requires_an_explicit_individually_authorized_character(): void
    {
        $officer = $this->character->replicate();
        $officer->forceFill(['external_character_id' => '42', 'name' => 'Officer Knight',
            'name_normalized' => 'officer knight'])->save();
        $this->driver->characterRoles = ['42' => 'leader', '99' => 'member'];
        $this->request->update(['kind' => 'application', 'user_id' => $this->owner->id]);
        $this->actingAs($this->owner);
        $form = Livewire::test(GuildAdmissionForm::class, ['guildId' => $this->guild->id]);
        $form->call('open', $this->request->id)->call('submit')->assertHasErrors('characterId');
        $form->set('characterId', $this->character->id)->call('submit')->assertForbidden();
        $form = Livewire::test(GuildAdmissionForm::class, ['guildId' => $this->guild->id]);
        $form->call('open', $this->request->id)->set('characterId', $officer->id)->call('submit')->assertHasNoErrors();
        $payload = json_decode(GameBridgeOperation::query()->sole()->payload, true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('42', $payload['actor_id']);
        $this->assertSame('officer', $payload['authority']);
    }

    public function test_processing_reservation_survives_expiration_and_cannot_be_replaced_by_an_invitation(): void
    {
        $this->start();
        $this->request->update(['expires_at' => now()->subMinute()]);
        $this->artisan('game:guilds:expire-requests')->assertSuccessful();
        $this->assertSame('processing', $this->request->refresh()->state);
        $officer = $this->character->replicate();
        $officer->forceFill(['external_character_id' => '42', 'name' => 'Officer Knight',
            'name_normalized' => 'officer knight'])->save();
        try {
            app(ManageGuildRecruitment::class)->invite($this->owner, $this->guild,
                $this->character->name, 'Another invitation', $officer->id);
            $this->fail('A new invitation replaced an uncertain processing grant.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('processing', $this->request->refresh()->state);
            $this->assertNotNull($this->request->active_key);
        }
    }

    public function test_missing_expired_acknowledgement_requires_verification_instead_of_a_new_command(): void
    {
        $this->start();
        $operation = GameBridgeOperation::query()->sole();
        $operation->update(['expires_at' => time() - 1]);
        $this->bridge->commands = [];
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('unknown', $operation->refresh()->state);
        $this->assertSame('processing', $this->request->refresh()->state);
        $this->assertSame(1, $this->bridge->sends);
        $this->assertNull($operation->finalized_at);
    }

    public function test_runtime_admission_keeps_consent_and_reservation_until_engine_confirmation(): void
    {
        config()->set('game-guilds.write_backend', 'bridge');
        $this->start();
        $operation = GameBridgeOperation::query()->sole();
        $this->assertSame('guild.join.v2', $operation->operation);
        $this->bridge->resultCodes[$operation->id] = 'runtime_pending';
        $this->bridge->resultData[$operation->id] = ['guild_committed' => 1, 'runtime' => 'pending'];
        $this->joinedSnapshot();
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('processing', $this->request->refresh()->state);
        $this->assertNull($operation->refresh()->finalized_at);
        $this->assertDatabaseCount('guild_character_reservations', 1);
        $this->bridge->states[$operation->id] = 'applied';
        $this->bridge->resultCodes[$operation->id] = 'joined';
        app(ReconcileGameBridgeOperation::class)->run($operation);
        $this->assertSame('accepted', $this->request->refresh()->state);
        $this->assertNotNull($operation->refresh()->finalized_at);
        $this->assertDatabaseCount('guild_character_reservations', 0);
    }

    public function test_runtime_does_not_silently_fall_back_to_offline_protocol(): void
    {
        config()->set('game-guilds.write_backend', 'bridge');
        $this->bridge->unsupportedOperations = ['guild.join.v2'];
        $this->expectException(GameBridgeException::class);
        try {
            $this->start();
        } finally {
            $this->assertDatabaseCount('game_bridge_operations', 0);
            $this->assertSame('pending', $this->request->refresh()->state);
        }
    }

    private function start(): void
    {
        app(RequestGuildAdmission::class)->request($this->owner, $this->request);
    }

    private function joinedSnapshot(): void
    {
        $datasets = $this->driver->guilds->datasets;
        $datasets['ranks'] = [['external_id' => '1', 'guild_id' => '1', 'name' => 'Member', 'level' => 1]];
        $datasets['memberships'] = [['external_id' => '99', 'guild_id' => '1', 'character_id' => '99',
            'rank_id' => '1', 'nick' => '']];
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
    }
}
