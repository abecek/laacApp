<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Data\GuildLifecycleSnapshotData;
use App\Application\GameGuild\War\AdminManageGuildWar;
use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Application\GameGuild\War\Data\GuildWarStakeContextData;
use App\Application\GameGuild\War\GuildWarQueries;
use App\Application\GameGuild\War\ManageGuildWar;
use App\Application\GameGuild\War\NoGuildWarStakes;
use App\Application\GameGuild\War\PublishGuildWarCommand;
use App\Application\GameGuild\War\ReadGuildWarAgreements;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildWarScoring;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameGuildWars\Pages\ViewGameGuildWar;
use App\Filament\Resources\GameGuildWars\RelationManagers\KillsRelationManager;
use App\Filament\Resources\GuildOperations\GuildOperationResource;
use App\Filament\Resources\GuildWarAgreements\GuildWarAgreementResource;
use App\Filament\Resources\GuildWarAgreements\Pages\ListGuildWarAgreements;
use App\Filament\Resources\GuildWarAgreements\Pages\ViewGuildWarAgreement;
use App\Filament\Resources\GuildWarAgreements\RelationManagers\EventsRelationManager;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Livewire\Public\GameGuild\GuildWarDiplomacy;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use App\Models\GameGuild\GameGuildWarKill;
use App\Models\GameGuild\GuildWarAgreement;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\Support\GameDriver\FakeGuildWarStakeHandler;
use Tests\TestCase;

class GuildWarDiplomacyTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    private FakeGameBridgeTransport $bridge;

    /** @var array<int, User> */
    private array $users;

    /** @var array<int, GameGuild> */
    private array $guilds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Cache::flush();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-bridge.enabled' => true, 'game-guilds.wars_enabled' => true,
            'game-guilds.wars_mode' => 'read_write', 'game-guilds.account_burst' => 100,
            'game-guilds.requests_per_hour' => 1000]);
        $this->driver = new FakeGuildDriver;
        $this->driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        foreach ([1, 2] as $side) {
            $this->users[$side] = $user = User::factory()->create();
            $user->gameAccountLinks()->create([...$this->scope(),
                'external_account_id' => (string) $side, 'status' => 'active']);
            GameCharacter::query()->create([...$this->scope(), 'external_character_id' => (string) $side,
                'external_account_id' => (string) $side, 'name' => 'Leader '.$side,
                'name_normalized' => 'leader '.$side, 'level' => 30, 'experience' => '10000',
                'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
            $this->guilds[$side] = GameGuild::query()->create([...$this->scope(),
                'external_id' => (string) $side, 'source_created_at' => 100, 'name' => 'Guild '.$side,
                'name_normalized' => 'guild '.$side, 'leader_id' => (string) $side,
                'data' => ['creationdata' => 100], 'last_sync_run_id' => 1, 'observed_at' => now()]);
        }
        $this->source(1);
    }

    public function test_declaration_freezes_presets_and_reserves_both_directions_without_source_writes(): void
    {
        $war = $this->declare();
        $this->assertSame('proposed', $war->state);
        $this->assertSame('both', $war->terms['surrender_sides']);
        $this->assertSame(0, $this->driver->writes);
        $this->assertSame(0, $this->bridge->sends);
        config()->set('game-guild-wars.surrender_after_days', 50);
        $this->assertSame(1, $war->refresh()->terms['surrender_after_days']);
        $this->source(2);
        $this->expectException(GuildActionRejectedException::class);
        app(ManageGuildWar::class)->declare($this->users[2], $this->guilds[2]->id, $this->guilds[1]->id, 7, 100);
    }

    public function test_invalid_presets_and_guest_or_foreign_leader_cannot_declare(): void
    {
        try {
            app(ManageGuildWar::class)->declare($this->users[1], $this->guilds[1]->id,
                $this->guilds[2]->id, 2, 777);
            $this->fail('Arbitrary conditions were accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('guild_war_agreements', 0);
        }
        $this->expectException(AuthorizationException::class);
        app(ManageGuildWar::class)->declare($this->users[2], $this->guilds[1]->id, $this->guilds[2]->id, 7, 100);
    }

    public function test_only_defender_accepts_and_actual_start_waits_for_capability(): void
    {
        $war = $this->declare();
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept');
        $this->assertSame('scheduled', $war->refresh()->state);
        $this->assertNull($war->started_at);
        config()->set('game-guilds.wars_mode', 'read_write');
        try {
            app(PublishGuildWarCommand::class)->run($war->id);
            $this->fail('Missing handler capability was bypassed.');
        } catch (GameBridgeException) {
            $this->assertDatabaseCount('game_bridge_operations', 0);
        }
    }

    public function test_read_only_wars_reject_new_declarations_but_still_close_active_wars(): void
    {
        $war = $this->active();
        config()->set(['game-guilds.mode' => 'read', 'game-guilds.wars_mode' => 'read']);
        $this->bridge->additionalOperations = ['guild.war.end.v1'];
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'peace');
        $this->source(1);
        app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'accept_peace');
        app(PublishGuildWarCommand::class)->run($war->id);
        $this->assertDatabaseHas('game_bridge_operations', ['operation' => 'guild.war.end.v1']);

        $this->expectException(GuildActionRejectedException::class);
        $this->expectExceptionMessage('Guild wars are set to read only.');
        $this->declare();
    }

    public function test_unilateral_notice_uses_minutes_and_defender_cannot_reject_it(): void
    {
        config()->set(['game-guild-wars.unilateral_enabled' => true,
            'game-guild-wars.unilateral_notice_minutes' => 15]);
        $war = $this->declare(true);
        $this->assertSame(now()->addMinutes(15)->timestamp, $war->scheduled_at->timestamp);
        $this->source(2);
        $this->expectException(GuildActionRejectedException::class);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'reject');
    }

    public function test_zero_unilateral_notice_means_immediately_due_not_already_active(): void
    {
        config()->set(['game-guild-wars.unilateral_enabled' => true,
            'game-guild-wars.unilateral_notice_minutes' => 0]);
        $war = $this->declare(true);
        $this->assertSame(now()->timestamp, $war->scheduled_at->timestamp);
        $this->assertSame('scheduled', $war->state);
    }

    public function test_peace_is_a_draw_even_with_a_non_equal_score_and_needs_opponent_acceptance(): void
    {
        $war = $this->active();
        app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'peace');
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept_peace');
        $this->assertSame('end_pending', $war->refresh()->state);
        $this->assertSame('draw', $war->pending_result['outcome']);
        $this->assertNull($war->outcome);
    }

    public function test_surrender_is_delayed_from_actual_start_and_can_be_restricted_to_one_side(): void
    {
        config()->set('game-guild-wars.surrender_sides', 'defender');
        $war = $this->active();
        try {
            app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'surrender');
            $this->fail('Aggressor bypassed surrender policy.');
        } catch (GuildActionRejectedException) {
            $this->assertSame('active', $war->refresh()->state);
        }
        $this->source(2);
        $this->travel(2)->days();
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'surrender');
        $this->assertSame('one', $war->refresh()->pending_result['outcome']);
    }

    public function test_zero_surrender_delay_allows_either_leader_to_surrender_immediately(): void
    {
        config()->set('game-guild-wars.surrender_after_days', 0);
        $war = $this->active();
        app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'surrender');
        $this->assertSame('two', $war->refresh()->pending_result['outcome']);
    }

    public function test_expiry_releases_pair_and_does_not_create_commands_or_change_assets(): void
    {
        $war = $this->declare();
        $this->travel(4)->days();
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame('expired', $war->refresh()->state);
        $this->assertNull($war->active_pair);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_actual_deleted_guild_requests_its_loss_without_fabricating_a_source_confirmation(): void
    {
        $war = $this->active();
        $this->guilds[1]->update(['deleted_at' => now()]);
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame('end_pending', $war->refresh()->state);
        $this->assertSame('two', $war->pending_result['outcome']);
        $this->assertNull($war->ended_at);
    }

    public function test_start_confirmation_survives_duplicate_reconciliation_and_peace_preserves_numeric_score(): void
    {
        $stakes = new FakeGuildWarStakeHandler;
        app()->instance(GuildWarStakeHandlerInterface::class, $stakes);
        $war = $this->declare();
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept');
        config()->set('game-guilds.wars_mode', 'read_write');
        $this->bridge->additionalOperations = ['guild.war.start.v1', 'guild.war.end.v1'];
        app(PublishGuildWarCommand::class)->run($war->id);
        $start = GameBridgeOperation::query()->sole();
        $this->assertSame('start_pending', $war->refresh()->state);
        $this->publication(1);
        $this->bridge->states[$start->id] = 'applied';
        $this->bridge->resultCodes[$start->id] = 'war_started';
        $this->bridge->resultData[$start->id] = ['war_id' => '77', 'started_at' => now()->timestamp,
            'runtime' => 'applied'];
        app(ReconcileGameBridgeOperation::class)->run($start);
        $this->assertSame('active', $war->refresh()->state);
        $this->assertSame(now()->timestamp, $war->started_at->timestamp);
        app(ReconcileGameBridgeOperation::class)->run($start->refresh());
        $this->assertDatabaseCount('game_bridge_operations', 1);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'peace');
        $this->source(1);
        app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'accept_peace');
        app(PublishGuildWarCommand::class)->run($war->id);
        $end = GameBridgeOperation::query()->latest('created_at')->latest('id')->firstOrFail();
        $this->publication(4);
        $this->bridge->states[$end->id] = 'applied';
        $this->bridge->resultCodes[$end->id] = 'war_ended';
        $this->bridge->resultData[$end->id] = ['war_id' => '77', 'started_at' => now()->timestamp,
            'ended_at' => now()->timestamp, 'runtime' => 'applied', 'outcome' => 'draw', 'reason' => 'peace',
            'one_kills' => 10, 'two_kills' => 2];
        app(ReconcileGameBridgeOperation::class)->run($end);
        $this->assertSame('ended', $war->refresh()->state);
        $this->assertSame('draw', $war->outcome);
        $this->assertSame(['one' => 10, 'two' => 2], $war->final_score);
        $stats = app(ReadGuildWarAgreements::class)->statistics($war);
        $this->assertSame('5.00', $stats['one']['ratio']);
        $this->assertSame(10, $stats['two']['deaths']);
        app(ReconcileGameBridgeOperation::class)->run($end->refresh());
        $this->assertCount(1, $stakes->reservations);
        $this->assertCount(1, $stakes->settlements);
        $this->assertSame('draw', $stakes->settlements[0]['outcome']);
        $this->assertSame('guild-war:'.$war->id.':settle', $stakes->settlements[0]['context']->operationKey);
    }

    public function test_declining_releases_the_same_future_escrow_context_once(): void
    {
        $stakes = new FakeGuildWarStakeHandler;
        app()->instance(GuildWarStakeHandlerInterface::class, $stakes);
        $war = $this->declare();
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'reject');
        $this->assertSame('rejected', $war->refresh()->state);
        $this->assertNull($war->active_pair);
        $this->assertCount(1, $stakes->reservations);
        $this->assertCount(1, $stakes->releases);
        $this->assertSame(['type' => 'none'], $stakes->releases[0]->terms['stake']);
        $this->assertArrayHasKey('one', $stakes->releases[0]->identities);
        $this->assertArrayHasKey('two', $stakes->releases[0]->identities);
    }

    public function test_a_start_acknowledged_after_source_termination_finalizes_the_original_result_once(): void
    {
        $stakes = new FakeGuildWarStakeHandler;
        app()->instance(GuildWarStakeHandlerInterface::class, $stakes);
        $war = $this->declare();
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept');
        config()->set('game-guilds.wars_mode', 'read_write');
        $this->bridge->additionalOperations = ['guild.war.start.v1', 'guild.war.end.v1'];
        app(PublishGuildWarCommand::class)->run($war->id);
        $command = GameBridgeOperation::query()->sole();
        $proof = ['war_id' => '77', 'started_at' => now()->timestamp, 'ended_at' => now()->timestamp,
            'reason' => 'frag_limit', 'outcome' => 'one', 'one_kills' => 100, 'two_kills' => 10,
            'terminal_id' => 'death:original'];
        $this->publication(4);
        $datasets = $this->driver->wars->datasets;
        $datasets['wars'][0]['terminal_receipt'] = json_encode($proof, JSON_THROW_ON_ERROR);
        $this->driver->wars = new GameGuildSnapshotData($datasets);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'war_already_ended';
        $this->bridge->resultData[$command->id] = [...$proof, 'runtime' => 'applied'];
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame('ended', $war->refresh()->state);
        $this->assertSame('one', $war->outcome);
        $this->assertSame(['one' => 100, 'two' => 10], $war->final_score);
        $this->assertNull($war->bridge_operation_id);
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());
        $this->assertCount(1, $stakes->settlements);
    }

    public function test_admin_pages_render_audit_and_management_permission_is_not_implied_by_being_an_admin(): void
    {
        $war = $this->active();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $page = Livewire::test(ListGuildWarAgreements::class);
        $page->assertSuccessful();
        $page->assertCanSeeTableRecords([$war]);
        Livewire::test(ViewGuildWarAgreement::class, ['record' => $war->id])->assertSuccessful();
        app(AdminManageGuildWar::class)->end($admin, $war->id, 'two', 'Confirmed rule violation');
        $this->assertSame('end_pending', $war->refresh()->state);
        $this->assertNull($war->outcome);
        $this->expectException(AuthorizationException::class);
        app(AdminManageGuildWar::class)->end(AdminUser::factory()->create(), $war->id, 'draw', 'No authority');
    }

    public function test_changed_leadership_invalidates_old_proposal_consent(): void
    {
        $war = $this->declare();
        $this->guilds[1]->update(['leader_id' => '999']);
        $this->source(2);
        $this->expectException(GuildActionRejectedException::class);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept');
    }

    public function test_observed_source_end_is_audited_within_schema_limit_and_finalized_once(): void
    {
        $war = $this->active();
        $source = $this->sourceWar();
        $source->update(['state' => 'ended', 'data' => [...$source->data, 'ended' => now()->timestamp]]);
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame('end_pending', $war->refresh()->state);
        $this->assertNull($war->pending_result);
        $this->assertNull($war->outcome);
        $event = $war->events()->latest('id')->firstOrFail();
        // SQLite does not enforce VARCHAR(32); assert the MariaDB storage contract explicitly.
        $this->assertLessThanOrEqual(32, strlen($event->action));
        $this->assertSame('source_end_check_requested', $event->action);
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame(1, $war->events()->where('action', 'source_end_check_requested')->count());

        config()->set('game-guilds.wars_mode', 'read_write');
        $this->bridge->additionalOperations = ['guild.war.end.v1'];
        app(PublishGuildWarCommand::class)->run($war->id);
        $command = GameBridgeOperation::query()->sole();
        $this->assertNull(json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR)['requested_result']);
        $this->publication(4);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'war_already_ended';
        $this->bridge->resultData[$command->id] = ['war_id' => '77', 'started_at' => now()->timestamp,
            'ended_at' => now()->timestamp, 'reason' => 'frag_limit', 'outcome' => 'two',
            'one_kills' => 0, 'two_kills' => 100, 'terminal_id' => 'death:confirmed', 'runtime' => 'applied'];
        $datasets = $this->driver->wars->datasets;
        $datasets['wars'][0]['terminal_receipt'] = json_encode(
            $this->bridge->resultData[$command->id], JSON_THROW_ON_ERROR,
        );
        $this->driver->wars = new GameGuildSnapshotData($datasets);
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame('ended', $war->refresh()->state);
        $this->assertSame('two', $war->outcome);
        $this->assertSame(['one' => 0, 'two' => 100], $war->final_score);
        $this->assertNull($war->active_pair);
        $this->assertNull($war->bridge_operation_id);
        $eventCount = $war->events()->count();
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame($eventCount, $war->events()->count());
    }

    public function test_a_delayed_start_receipt_can_advance_to_an_independently_confirmed_end(): void
    {
        $war = $this->declare();
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept');
        config()->set('game-guilds.wars_mode', 'read_write');
        $this->bridge->additionalOperations = ['guild.war.start.v1', 'guild.war.end.v1'];
        app(PublishGuildWarCommand::class)->run($war->id);
        $start = GameBridgeOperation::query()->sole();
        $this->bridge->states[$start->id] = 'applied';
        $this->bridge->resultCodes[$start->id] = 'war_started';
        $this->bridge->resultData[$start->id] = ['war_id' => '77', 'started_at' => now()->timestamp,
            'runtime' => 'applied'];
        $this->publication(4);
        $proof = ['war_id' => '77', 'started_at' => now()->timestamp, 'ended_at' => now()->timestamp,
            'reason' => 'frag_limit', 'outcome' => 'two', 'one_kills' => 0, 'two_kills' => 100,
            'terminal_id' => 'death:original'];
        $datasets = $this->driver->wars->datasets;
        $datasets['wars'][0]['terminal_receipt'] = json_encode($proof, JSON_THROW_ON_ERROR);
        $this->driver->wars = new GameGuildSnapshotData($datasets);
        app(ReconcileGameBridgeOperation::class)->run($start);
        $this->assertNotNull($start->refresh()->finalized_at);
        $this->assertSame('war_started', $start->result_code);
        $this->assertSame('active', $war->refresh()->state);
        $this->assertNull($war->bridge_operation_id);
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $end = GameBridgeOperation::query()->where('operation', 'guild.war.end.v1')->sole();
        $this->bridge->states[$end->id] = 'applied';
        $this->bridge->resultCodes[$end->id] = 'war_already_ended';
        $this->bridge->resultData[$end->id] = [...$proof, 'runtime' => 'applied'];
        app(ReconcileGameBridgeOperation::class)->run($end);
        $this->assertSame('ended', $war->refresh()->state);
        $this->assertSame('two', $war->outcome);
        $this->assertSame(['one' => 0, 'two' => 100], $war->final_score);
        $this->assertNull($war->active_pair);
    }

    public function test_an_expired_undelivered_war_envelope_is_delivered_unchanged_for_source_resolution(): void
    {
        $war = $this->declare();
        $this->source(2);
        app(ManageGuildWar::class)->act($this->users[2], $war->id, $this->guilds[2]->id, 'accept');
        config()->set('game-guilds.wars_mode', 'read_write');
        $this->bridge->additionalOperations = ['guild.war.start.v1'];
        app(PublishGuildWarCommand::class)->run($war->id);
        $command = GameBridgeOperation::query()->sole();
        $command->update(['expires_at' => time() - 1]);
        unset($this->bridge->commands[$command->id]);
        $sends = $this->bridge->sends;
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertSame($sends + 1, $this->bridge->sends);
        $delivered = $this->bridge->commands[$command->id];
        $this->assertSame($command->payload, $delivered->payload);
        $this->assertSame($command->payload_hash, $delivered->hash);
        $this->assertSame($command->expires_at, $delivered->expiresAt);
        $this->assertSame('start_pending', $war->refresh()->state);
        $this->assertNotNull($war->active_pair);
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'expired';
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());
        $this->assertSame('invalidated', $war->refresh()->state);
        $this->assertNull($war->active_pair);
        $this->assertNull($war->bridge_operation_id);
        $this->assertDatabaseCount('game_bridge_operations', 1);
    }

    public function test_time_limit_requests_source_decision_without_guessing_a_winner_from_partial_history(): void
    {
        $war = $this->active();
        $this->travel(8)->days();
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame('end_pending', $war->refresh()->state);
        $this->assertSame(['outcome' => 'source', 'reason' => 'time_limit'], $war->pending_result);
        $this->assertNull($war->outcome);
    }

    public function test_unissued_consent_is_invalidated_after_succession_and_releases_the_pair(): void
    {
        $war = $this->declare();
        $this->guilds[1]->update(['leader_id' => '999']);
        $this->artisan('game:guilds:process-wars')->assertSuccessful();
        $this->assertSame('invalidated', $war->refresh()->state);
        $this->assertNull($war->active_pair);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_proposer_cannot_accept_own_peace_and_surrender_cannot_skip_the_minimum_duration(): void
    {
        $war = $this->active();
        app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'peace');
        foreach (['accept_peace', 'surrender'] as $action) {
            try {
                app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, $action);
                $this->fail('War conditions were bypassed.');
            } catch (GuildActionRejectedException) {
                $this->assertSame('active', $war->refresh()->state);
            }
        }
    }

    public function test_future_escrow_boundary_rejects_real_assets_and_zero_deaths_never_divide_by_zero(): void
    {
        $stats = app(GuildWarScoring::class)->statistics(5, 0);
        $this->assertSame('—', $stats['one']['ratio']);
        $this->assertSame('0.00', $stats['two']['ratio']);
        $this->assertInstanceOf(NoGuildWarStakes::class, app(GuildWarStakeHandlerInterface::class));
        $this->expectException(GuildActionRejectedException::class);
        app(NoGuildWarStakes::class)->reserve(new GuildWarStakeContextData(1, 'war:1:reserve', [],
            ['stake' => ['type' => 'gold', 'amount' => 1000]]));
    }

    public function test_public_forms_are_local_only_and_render_guest_safe_actions(): void
    {
        Livewire::test(GuildWarDiplomacy::class)->assertSuccessful()->assertDontSee('Declare war');
        $this->actingAs($this->users[1]);
        Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[2]->id])
            ->call('openDeclaration')->assertSee('Declare war')->assertSee('Guild 2')
            ->assertSet('actingGuildId', $this->guilds[1]->id)->assertSet('enemyGuildId', $this->guilds[2]->id);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_profile_modal_fixes_opponent_and_prefills_the_only_other_owned_leader(): void
    {
        GameCharacter::query()->where('external_character_id', '2')->update(['external_account_id' => '1']);
        $this->actingAs($this->users[1]);
        $form = Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[1]->id])
            ->call('openDeclaration')->assertSet('showDeclaration', true)
            ->assertSet('enemyGuildId', $this->guilds[1]->id)
            ->assertSet('actingGuildId', $this->guilds[2]->id)
            ->assertSee('Leader 2')->assertDontSee('wire:model.live.debounce.400ms="enemySearch"', false);
        $this->source(2);
        $form->call('declare')->assertHasNoErrors()->assertSet('showDeclaration', false);
        $this->assertDatabaseHas('guild_war_agreements', ['guild_one_id' => $this->guilds[2]->id,
            'guild_two_id' => $this->guilds[1]->id]);
    }

    public function test_own_profile_without_another_leader_does_not_offer_a_self_war(): void
    {
        $this->actingAs($this->users[1]);
        Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[1]->id])
            ->assertDontSee('Declare war')->assertSee('You have no eligible leader in another guild.')
            ->call('openDeclaration')->assertHasErrors('war')->assertSet('showDeclaration', false);
        $this->assertDatabaseCount('guild_war_agreements', 0);
    }

    public function test_forged_attacker_equal_to_profile_target_stays_in_modal_without_writing(): void
    {
        GameCharacter::query()->where('external_character_id', '2')->update(['external_account_id' => '1']);
        $this->actingAs($this->users[1]);
        Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[1]->id])
            ->call('openDeclaration')->set('actingGuildId', $this->guilds[1]->id)->call('declare')
            ->assertHasErrors('war')->assertSet('showDeclaration', true)
            ->assertSee('Choose two different guilds.');
        $this->assertDatabaseCount('guild_war_agreements', 0);
    }

    public function test_profile_opponent_cannot_be_replaced_with_a_forged_picker_call(): void
    {
        $this->actingAs($this->users[1]);
        Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[2]->id])
            ->call('openDeclaration')->call('selectOpponent', $this->guilds[1]->id)->assertStatus(409);
        $this->assertDatabaseCount('guild_war_agreements', 0);
    }

    public function test_global_picker_excludes_self_and_clears_opponent_when_attacker_changes(): void
    {
        GameCharacter::query()->where('external_character_id', '2')->update(['external_account_id' => '1']);
        $this->actingAs($this->users[1]);
        $form = Livewire::test(GuildWarDiplomacy::class)->call('openDeclaration')->assertSet('actingGuildId', 0)
            ->set('actingGuildId', $this->guilds[1]->id)->set('enemySearch', 'guild');
        $form->assertViewHas('enemies', fn ($guilds) => $guilds->modelKeys() === [$this->guilds[2]->id]);
        $form->call('selectOpponent', $this->guilds[2]->id)->assertSet('enemyGuildId', $this->guilds[2]->id)
            ->assertSee('wire:key="war-leader-select"', false)->assertDontSee('wire:key="war-leader-prefilled"', false);
        $form->assertViewHas('declarers', fn ($guilds) => $guilds->count() === 2);
        $form->set('actingGuildId', $this->guilds[2]->id)->assertSet('enemyGuildId', 0)
            ->call('declare')->assertHasErrors('enemyGuildId')->assertSet('showDeclaration', true);
        $this->assertDatabaseCount('guild_war_agreements', 0);
    }

    public function test_modal_reports_lost_leadership_without_closing_or_recording_a_declaration(): void
    {
        $this->actingAs($this->users[1]);
        $form = Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[2]->id])
            ->call('openDeclaration');
        $this->guilds[1]->update(['leader_id' => '999']);
        $form->call('declare')->assertHasErrors('war')->assertSet('showDeclaration', true)
            ->assertSee('You can no longer declare war for this guild.');
        $this->assertDatabaseCount('guild_war_agreements', 0);
    }

    public function test_general_wars_page_prefills_a_single_leader_without_offering_an_empty_selection(): void
    {
        $this->actingAs($this->users[1]);
        Livewire::test(GuildWarDiplomacy::class)->call('openDeclaration')
            ->assertSet('actingGuildId', $this->guilds[1]->id)
            ->assertSee('wire:key="war-leader-prefilled"', false)
            ->assertDontSee('wire:key="war-leader-select"', false)
            ->call('selectOpponent', $this->guilds[2]->id)
            ->assertSet('actingGuildId', $this->guilds[1]->id);
    }

    public function test_profile_with_multiple_other_owned_leaders_requires_selection_and_keeps_the_fixed_target(): void
    {
        GameCharacter::query()->where('external_character_id', '2')->update(['external_account_id' => '1']);
        $character = GameCharacter::query()->where('external_character_id', '2')->firstOrFail()->replicate();
        $character->fill(['external_character_id' => '3', 'name' => 'Leader 3', 'name_normalized' => 'leader 3'])
            ->save();
        $guild = $this->guilds[2]->replicate();
        $guild->fill(['external_id' => '3', 'leader_id' => '3', 'name' => 'Guild 3', 'name_normalized' => 'guild 3'])
            ->save();
        $this->actingAs($this->users[1]);
        $form = Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[1]->id])
            ->call('openDeclaration')->assertSet('actingGuildId', 0)
            ->assertSee('wire:key="war-leader-select"', false);
        $expectedGuildIds = [$this->guilds[2]->id, $guild->id];
        $form->assertViewHas('declarers', fn ($guilds) => $guilds->values()->modelKeys() === $expectedGuildIds);
        $form->call('declare')->assertHasErrors('actingGuildId')
            ->set('actingGuildId', $guild->id)->assertSet('enemyGuildId', $this->guilds[1]->id)
            ->assertSee('wire:key="war-leader-select"', false);
    }

    public function test_modal_rechecks_stale_target_and_preserves_inputs_until_dismissed(): void
    {
        $this->actingAs($this->users[1]);
        $form = Livewire::test(GuildWarDiplomacy::class, ['guildId' => $this->guilds[2]->id])
            ->call('openDeclaration')->set('days', 3);
        $this->guilds[2]->update(['source_missing_at' => now()]);
        $form->call('declare')->assertHasErrors('war')->assertSet('showDeclaration', true)->assertSet('days', 3)
            ->assertSee('The selected guild is no longer available.')
            ->call('closeModal')->assertSet('showDeclaration', false)->assertHasNoErrors();
        $this->assertDatabaseCount('guild_war_agreements', 0);
    }

    public function test_scheduled_end_uses_planned_start_then_source_confirmed_start(): void
    {
        config()->set('game-guild-wars.unilateral_enabled', true);
        $war = $this->declare(true);
        $end = $war->scheduled_at->copy()->addDays(7)->utc()->format('Y-m-d H:i').' UTC';
        Livewire::test(GuildWarDiplomacy::class)->assertSeeInOrder(['Scheduled start', 'Scheduled end', $end]);
        $war->update(['state' => 'active', 'started_at' => $war->scheduled_at->copy()->addHours(2)]);
        $actualEnd = $war->refresh()->started_at->copy()->addDays(7)->utc()->format('Y-m-d H:i').' UTC';
        Livewire::test(GuildWarDiplomacy::class)->assertSeeInOrder(['Scheduled end', $actualEnd]);
        $war->update(['state' => 'ended', 'ended_at' => $war->started_at->copy()->addHour()]);
        Livewire::test(GuildWarDiplomacy::class)->assertSeeInOrder([
            'data-war-dates="scheduled"', 'Scheduled start', 'Scheduled end',
            'data-war-dates="actual"', 'Started', 'Ended',
        ], false);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_admin_removes_unstarted_agreement_without_losing_audit_or_replacing_its_result(): void
    {
        $war = $this->declare();
        app(AdminManageGuildWar::class)->remove($this->warAdmin(), $war->id, 'unresolved', 'Duplicate proposal');
        $this->assertSoftDeleted($war);
        $this->assertNull($war->refresh()->active_pair);
        $this->assertSame('cancelled', $war->state);
        $this->assertSame(2, $war->events()->count());
        $this->assertSame(0, app(ReadGuildWarAgreements::class)->query()->count());
        $this->assertSame(0, $this->bridge->sends);
        $this->expectException(AuthorizationException::class);
        app(AdminManageGuildWar::class)->remove(AdminUser::factory()->create(), $war->id, 'draw', 'Unauthorized');
    }

    public function test_active_war_removal_waits_for_source_then_keeps_unresolved_score_and_releases_stakes(): void
    {
        $stakes = new FakeGuildWarStakeHandler;
        app()->instance(GuildWarStakeHandlerInterface::class, $stakes);
        $war = $this->active();
        app(AdminManageGuildWar::class)->remove($this->warAdmin(), $war->id, 'unresolved', 'Administrative stop');
        $this->assertSame('end_pending', $war->refresh()->state);
        $this->assertNull($war->deleted_at);
        $this->assertNull($war->outcome);
        $this->assertSame('unresolved', $war->pending_result['outcome']);
        config()->set('game-guilds.wars_mode', 'read_write');
        $this->bridge->additionalOperations = ['guild.war.end.v1'];
        app(PublishGuildWarCommand::class)->run($war->id);
        $end = GameBridgeOperation::query()->sole();
        $this->publication(4);
        $this->bridge->states[$end->id] = 'applied';
        $this->bridge->resultCodes[$end->id] = 'war_ended';
        $this->bridge->resultData[$end->id] = ['war_id' => '77', 'started_at' => now()->timestamp,
            'ended_at' => now()->timestamp, 'runtime' => 'applied', 'outcome' => 'unresolved',
            'reason' => 'administrative', 'one_kills' => 10, 'two_kills' => 2];
        app(ReconcileGameBridgeOperation::class)->run($end);
        $this->assertSoftDeleted($war);
        $this->assertSame('ended', $war->refresh()->state);
        $this->assertSame('unresolved', $war->outcome);
        $this->assertSame(['one' => 10, 'two' => 2], $war->final_score);
        $this->assertCount(1, $stakes->releases);
        $this->assertCount(0, $stakes->settlements);
        $source = GameGuildWar::query()->sole();
        $this->assertSame('unresolved', app(GuildWarQueries::class)->score($source)['outcome']);
    }

    public function test_pending_command_prevents_administrative_removal_and_navigation_is_unambiguous(): void
    {
        $admin = $this->warAdmin();
        $war = $this->active();
        $war->update(['state' => 'start_pending']);
        try {
            app(AdminManageGuildWar::class)->remove($admin, $war->id, 'unresolved', 'Do not race a command');
            $this->fail('An uncertain source operation was removed.');
        } catch (GuildActionRejectedException) {
            $this->assertNull($war->refresh()->deleted_at);
        }
        $this->assertSame(34, GuildWarAgreementResource::getNavigationSort());
        $this->assertSame(35, GuildOperationResource::getNavigationSort());
    }

    public function test_admin_end_form_defaults_to_unresolved_and_deleted_agreements_keep_a_readable_view(): void
    {
        $admin = $this->warAdmin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');
        $war = $this->active();
        Livewire::test(ViewGuildWarAgreement::class, ['record' => $war->id])
            ->mountAction('endWar')->assertActionDataSet(['outcome' => 'unresolved']);
        app(AdminManageGuildWar::class)->end($admin, $war->id, 'one', 'Explicit winner decision');
        $this->assertSame('one', $war->refresh()->pending_result['outcome']);
        $war->update(['state' => 'ended', 'active_pair' => null, 'outcome' => 'one']);
        app(AdminManageGuildWar::class)->remove($admin, $war->id, 'unresolved', 'Archive finished agreement');
        $this->assertSame('one', $war->refresh()->outcome);
        Livewire::test(ViewGuildWarAgreement::class, ['record' => $war->id])->assertSuccessful();
    }

    public function test_admin_agreement_view_shows_frozen_terms_and_planned_and_actual_dates(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $war = $this->declare();
        $this->assertNull(app(ReadGuildWarAgreements::class)->scheduledEnd($war));
        $scheduled = now()->addHours(2)->startOfSecond();
        $war->update(['state' => 'scheduled', 'scheduled_at' => $scheduled]);
        Livewire::test(ViewGuildWarAgreement::class, ['record' => $war->id])->assertSuccessful()
            ->assertSee('Frag limit')->assertSee('Duration (days)')->assertSee('Surrender after (days)')
            ->assertSeeInOrder(['Frag limit', '100', 'Duration (days)', '7'])
            ->assertSee('Scheduled start (UTC)')->assertSee('Scheduled end (UTC)')
            ->assertSee($scheduled->format('Y-m-d H:i:s'))
            ->assertSee($scheduled->copy()->addDays(7)->format('Y-m-d H:i:s'));
        $started = $scheduled->copy()->addHours(3);
        $war->update(['state' => 'active', 'started_at' => $started]);
        Livewire::test(ViewGuildWarAgreement::class, ['record' => $war->id])->assertSuccessful()
            ->assertSee('Started at (UTC)')->assertSee($started->format('Y-m-d H:i:s'))
            ->assertSee($started->copy()->addDays(7)->format('Y-m-d H:i:s'));
    }

    public function test_source_war_view_uses_the_same_confirmed_admin_end_workflow(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $agreement = $this->active();
        $source = $this->sourceWar();
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])
            ->assertActionVisible('endWar')->mountAction('endWar')
            ->assertActionDataSet(['outcome' => 'unresolved'])->assertSuccessful();
        $this->assertSame('active', $agreement->refresh()->state);
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])
            ->callAction('endWar', ['outcome' => 'draw', 'reason' => 'Stop from the source war view'])
            ->assertHasNoActionErrors();
        $this->assertSame('end_pending', $agreement->refresh()->state);
        $this->assertSame('draw', $agreement->pending_result['outcome']);
        $this->assertNull($agreement->outcome);
        $this->assertSame('active', $source->refresh()->state);
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])->assertActionHidden('endWar');
    }

    public function test_source_war_view_displays_matching_rules_dates_and_archived_agreement_conditions(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $agreement = $this->active();
        $agreement->update(['terms' => [...$agreement->terms, 'frag_limit' => 5, 'duration_days' => 3],
            'scheduled_at' => now()->subMinutes(2)]);
        $source = $this->sourceWar();
        config()->set('game-guild-wars.default_frag_limit', 200);
        foreach ([false, true] as $archived) {
            if ($archived) {
                $agreement->delete();
            }
            Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])
                ->assertSeeInOrder(['Recorded score', 'Started (UTC)', 'Ended (UTC)', 'War conditions'])
                ->assertSeeInOrder(['Frag limit', '5', 'Duration (days)', '3'])
                ->assertSee('Scheduled start (UTC)')->assertSee('Scheduled end (UTC)')
                ->assertSee(now()->addDays(3)->format('Y-m-d H:i:s'))
                ->assertSee('href="'.GuildWarAgreementResource::getUrl('view', ['record' => $agreement]).'"', false);
        }
        $source->update(['external_id' => '999']);
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])
            ->assertSee('No matching LAAC agreement; original war conditions are unavailable.')
            ->assertDontSee('Duration (days)');
    }

    public function test_source_war_cannot_end_an_unrelated_reused_missing_or_finished_war(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $agreement = $this->active();
        $source = $this->sourceWar();
        foreach ([['external_id' => '999'], ['guild_one_id' => '999'],
            ['data' => [...$source->data, 'started' => now()->timestamp + 1]],
            ['source_missing_at' => now()], ['state' => 'ended']] as $attributes) {
            $original = $source->only(array_keys($attributes));
            $source->update($attributes);
            Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])->assertActionHidden('endWar');
            $source->update($original);
        }
        $source->driver_profile = 'other';
        $this->assertNull(app(ReadGuildWarAgreements::class)->forSource($source));
        $this->assertSame('active', $agreement->refresh()->state);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_source_war_end_action_requires_management_permission_and_a_live_agreement(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->warAdmin();
        $agreement = $this->active();
        $source = $this->sourceWar();
        $viewer = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'war-viewer', 'name' => 'War viewer']);
        $role->permissions()->attach(AdminPermission::query()
            ->where('key', AdminPermissionKey::GameGuildWarsView->value)->valueOrFail('id'));
        $viewer->roles()->attach($role);
        $this->actingAs($viewer, 'admin');
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])
            ->assertActionHidden('endWar')->assertSuccessful();
        $this->actingAs($admin, 'admin');
        $agreement->delete();
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])->assertActionHidden('endWar');
        $this->assertSame('active', $source->refresh()->state);
    }

    public function test_war_kill_guild_columns_show_historical_names_and_safe_admin_links(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $source = $this->sourceWar();
        $kill = GameGuildWarKill::query()->create([...$this->scope(), 'external_id' => '100', 'war_id' => '77',
            'guild_id' => '2', 'target_guild_id' => '1', 'occurred_at' => now()->timestamp,
            'last_sync_run_id' => 1, 'observed_at' => now(),
            'data' => ['killer' => 'Defender', 'target' => 'Attacker']]);
        $manager = Livewire::test(KillsRelationManager::class, ['ownerRecord' => $source,
            'pageClass' => ViewGameGuildWar::class])->assertCanSeeTableRecords([$kill]);
        $page = $manager->instance();
        assert($page instanceof HasTable);
        $killer = $page->getTable()->getColumn('guild_id')->record($kill);
        $victim = $page->getTable()->getColumn('target_guild_id')->record($kill);
        assert($killer instanceof TextColumn && $victim instanceof TextColumn);
        $this->assertSame('Guild 2', $killer->formatState('2'));
        $this->assertSame('Guild 1', $victim->formatState('1'));
        $this->assertSame(GameGuildResource::getUrl('view', ['record' => $this->guilds[2]]), $killer->getUrl());
        $this->assertSame(GameGuildResource::getUrl('view', ['record' => $this->guilds[1]]), $victim->getUrl());
        $this->guilds[2]->update(['source_created_at' => now()->timestamp + 1, 'name' => 'Reused guild ID']);
        $this->guilds[1]->delete();
        $page = Livewire::test(KillsRelationManager::class, ['ownerRecord' => $source,
            'pageClass' => ViewGameGuildWar::class])->instance();
        assert($page instanceof HasTable);
        foreach (['guild_id' => 'Guild 2', 'target_guild_id' => 'Guild 1'] as $field => $name) {
            $column = $page->getTable()->getColumn($field)->record($kill);
            assert($column instanceof TextColumn);
            $this->assertSame($name, $column->formatState($kill->{$field}));
            $this->assertNull($column->getUrl());
        }
    }

    public function test_war_killer_and_victim_link_to_current_scoped_public_owners(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $source = $this->sourceWar();
        $kill = GameGuildWarKill::query()->create([...$this->scope(), 'external_id' => '101', 'war_id' => '77',
            'guild_id' => '1', 'target_guild_id' => '2', 'occurred_at' => now()->timestamp,
            'last_sync_run_id' => 1, 'observed_at' => now(),
            'data' => ['killer' => 'Leader 1', 'target' => 'Leader 2']]);
        $resolved = app(GuildWarQueries::class)->withCharacterOwners(GameGuildWarKill::query())->findOrFail($kill->id);
        $this->assertSame($this->users[1]->id, $resolved->killer_public_user_id);
        $this->assertSame($this->users[2]->id, $resolved->target_public_user_id);
        $page = Livewire::test(KillsRelationManager::class, ['ownerRecord' => $source,
            'pageClass' => ViewGameGuildWar::class])->assertCanSeeTableRecords([$kill])->instance();
        assert($page instanceof HasTable);
        foreach (['killer' => 1, 'target' => 2] as $field => $side) {
            $this->assertSame(PublicUserResource::getUrl('view', ['record' => $this->users[$side]]),
                $page->getTable()->getColumn('data.'.$field)->record($resolved)->getUrl());
        }
        $duplicate = GameCharacter::query()->where('external_character_id', '1')->firstOrFail()->replicate();
        $duplicate->driver_profile = 'other';
        $duplicate->external_character_id = '99';
        $duplicate->save();
        $resolved = app(GuildWarQueries::class)->withCharacterOwners(GameGuildWarKill::query())->findOrFail($kill->id);
        $this->assertSame($this->users[1]->id, $resolved->killer_public_user_id);
        $duplicate->fill(['driver_profile' => 'test', 'external_character_id' => '99', 'external_account_id' => '2']);
        $duplicate->save();
        $resolved = app(GuildWarQueries::class)->withCharacterOwners(GameGuildWarKill::query())->findOrFail($kill->id);
        $this->assertNull($resolved->killer_public_user_id);
        $duplicate->delete();
        $this->users[2]->gameAccountLinks()->update(['status' => 'disabled']);
        GameCharacter::query()->where('external_character_id', '1')->update(['source_missing_at' => now()]);
        $resolved = app(GuildWarQueries::class)->withCharacterOwners(GameGuildWarKill::query())->findOrFail($kill->id);
        $this->assertNull($resolved->killer_public_user_id);
        $this->assertNull($resolved->target_public_user_id);
        $this->assertNull($page->getTable()->getColumn('data.killer')->record($resolved)->getUrl());
        $this->assertNull($page->getTable()->getColumn('data.target')->record($resolved)->getUrl());
    }

    public function test_source_war_aggressor_and_defender_names_link_to_admin_guild_views(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->warAdmin(), 'admin');
        $source = $this->sourceWar();
        foreach ([1, 2] as $side) {
            Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])
                ->assertSee('href="'.GameGuildResource::getUrl('view', ['record' => $this->guilds[$side]]).'"', false);
        }
        $oldUrl = GameGuildResource::getUrl('view', ['record' => $this->guilds[2]]);
        $this->guilds[2]->update(['source_created_at' => now()->timestamp + 1]);
        Livewire::test(ViewGameGuildWar::class, ['record' => $source->id])->assertDontSee('href="'.$oldUrl.'"', false);
    }

    public function test_war_journal_links_both_guilds_and_keeps_historical_names_for_missing_incarnations(): void
    {
        $war = $this->declare();
        $admin = $this->warAdmin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');
        app(AdminManageGuildWar::class)->remove($admin, $war->id, 'unresolved', 'Archive proposal');
        $journal = Livewire::test(EventsRelationManager::class, ['ownerRecord' => $war->refresh(),
            'pageClass' => ViewGuildWarAgreement::class]);
        $journal->assertSee('Aggressor')->assertSee('Defender')->assertSee('Guild 1')->assertSee('Guild 2');
        $page = $journal->instance();
        assert($page instanceof HasTable);
        $event = $war->events()->with(['agreement.guildOne', 'agreement.guildTwo'])->firstOrFail();
        $column = $page->getTable()->getColumn('identities.one.name');
        $this->assertSame(GameGuildResource::getUrl('view', ['record' => $this->guilds[1]]),
            $column->record($event)->getUrl());
        $defender = $page->getTable()->getColumn('identities.two.name');
        $this->assertSame(GameGuildResource::getUrl('view', ['record' => $this->guilds[2]]),
            $defender->record($event)->getUrl());
        $this->guilds[2]->update(['source_created_at' => 999, 'name' => 'Reused identity']);
        $event->unsetRelation('agreement');
        $this->assertNull($defender->record($event)->getUrl());
        $this->assertSame('Guild 2', $defender->record($event)->getState());
        $this->guilds[1]->delete();
        $event->unsetRelation('agreement');
        $this->assertNull($column->record($event)->getUrl());
    }

    #[DataProvider('confirmedWarActions')]
    public function test_war_decisions_use_an_application_modal_without_mutating_on_open_or_cancel(
        string $action, int $side, string $expectedState,
    ): void {
        $war = $this->declare();
        $this->source($side);
        $this->actingAs($this->users[$side]);
        $form = Livewire::test(GuildWarDiplomacy::class)->assertDontSee('wire:confirm', false)
            ->call('openWarAction', $war->id, $this->guilds[$side]->id, $action)
            ->assertSet('pendingWarAction.action', $action)->assertSee('war-action-title-', false);
        $this->assertSame('proposed', $war->refresh()->state);
        $this->assertSame(1, $war->events()->count());
        $form->call('closeModal')->assertSet('pendingWarAction', null);
        $this->assertSame('proposed', $war->refresh()->state);
        $form->call('openWarAction', $war->id, $this->guilds[$side]->id, $action)
            ->call('act')->assertHasNoErrors()->assertSet('pendingWarAction', null);
        $this->assertSame($expectedState, $war->refresh()->state);
        $this->assertSame(0, $this->bridge->sends);
    }

    /** @return array<string, array{string, int, string}> */
    public static function confirmedWarActions(): array
    {
        return ['accept' => ['accept', 2, 'scheduled'], 'reject' => ['reject', 2, 'rejected'],
            'withdraw' => ['withdraw', 1, 'withdrawn']];
    }

    public function test_changed_agreement_is_rechecked_on_confirmation_and_error_remains_in_the_modal(): void
    {
        $war = $this->declare();
        $this->actingAs($this->users[2]);
        $form = Livewire::test(GuildWarDiplomacy::class)
            ->call('openWarAction', $war->id, $this->guilds[2]->id, 'accept');
        app(ManageGuildWar::class)->act($this->users[1], $war->id, $this->guilds[1]->id, 'withdraw');
        $this->source(2);
        $form->call('act')->assertHasErrors('war')->assertSet('pendingWarAction.action', 'accept');
        $this->assertSame('withdrawn', $war->refresh()->state);
    }

    public function test_war_action_cannot_be_confirmed_without_an_open_confirmation(): void
    {
        $this->actingAs($this->users[1]);
        Livewire::test(GuildWarDiplomacy::class)->call('act')->assertStatus(409);
        $this->assertDatabaseCount('guild_war_events', 0);
    }

    public function test_public_agreement_names_link_to_surviving_guilds_on_both_views(): void
    {
        $war = $this->declare();
        $oneUrl = public_route('guilds.show', ['guildId' => $this->guilds[1]->id]);
        $twoUrl = public_route('guilds.show', ['guildId' => $this->guilds[2]->id]);
        foreach ([null, $this->guilds[1]->id] as $guildId) {
            Livewire::test(GuildWarDiplomacy::class, ['guildId' => $guildId])
                ->assertSee('href="'.$oneUrl.'"', false)->assertSee('href="'.$twoUrl.'"', false);
        }
        $reader = app(ReadGuildWarAgreements::class);
        $this->guilds[2]->update(['source_missing_at' => now()]);
        $war->unsetRelation('guildTwo');
        $this->assertNull($reader->participantUrl($war, 'two'));
        Livewire::test(GuildWarDiplomacy::class)->assertSee('Guild 2')
            ->assertDontSee('href="'.$twoUrl.'"', false)->assertSee('href="'.$oneUrl.'"', false);
        $this->guilds[2]->update(['source_missing_at' => null, 'source_created_at' => 999]);
        $war->unsetRelation('guildTwo');
        $this->assertNull($reader->participantUrl($war, 'two'));
    }

    #[DataProvider('participantNameOrders')]
    public function test_action_groups_always_show_aggressor_before_defender_regardless_of_guild_names(
        string $aggressorName, string $defenderName,
    ): void {
        $this->guilds[1]->update(['name' => $aggressorName]);
        $this->guilds[2]->update(['name' => $defenderName]);
        $this->declare();
        GameCharacter::query()->where('external_character_id', '2')->update(['external_account_id' => '1']);
        $this->actingAs($this->users[1]);
        foreach ([null, $this->guilds[1]->id] as $guildId) {
            Livewire::test(GuildWarDiplomacy::class, ['guildId' => $guildId])
                ->assertSeeInOrder(['data-war-actions="aggressor"', 'Withdraw',
                    'data-war-actions="defender"', 'Accept', 'Reject'], false)
                ->assertSee('laac-war-side--aggressor', false)->assertSee('Aggressor')->assertSee('Defender');
        }
    }

    /** @return array<string, array{string, string}> */
    public static function participantNameOrders(): array
    {
        return ['aggressor first alphabetically' => ['Alpha guild', 'Zulu guild'],
            'defender first alphabetically' => ['Zulu guild', 'Alpha guild']];
    }

    public function test_awaiting_start_tooltip_shows_utc_schedule_and_explains_overdue_confirmation(): void
    {
        config()->set(['game-guild-wars.unilateral_enabled' => true,
            'game-guild-wars.unilateral_notice_minutes' => 15]);
        $war = $this->declare(true);
        $date = $war->scheduled_at->copy()->utc()->format('Y-m-d H:i').' UTC';
        $message = 'Scheduled time has passed. Waiting for game confirmation.';
        Livewire::test(GuildWarDiplomacy::class)->assertSee('Awaiting start')->assertSee('role="tooltip"', false)
            ->assertSee($date)->assertDontSee($message);
        $this->travel(16)->minutes();
        Livewire::test(GuildWarDiplomacy::class)->assertSee($date)->assertSee($message);
        $this->assertSame('scheduled', $war->refresh()->state);
        $this->assertNull($war->started_at);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function publicEndReasons(): iterable
    {
        yield 'English frag limit' => ['frag_limit', '', 'Frag limit reached'];
        yield 'Polish frag limit' => ['frag_limit', '/pl', 'Osiągnięto limit fragów'];
        yield 'Portuguese frag limit' => ['frag_limit', '/br', 'Limite de frags atingido'];
        yield 'English time limit' => ['time_limit', '', 'War time limit reached'];
        yield 'Polish time limit' => ['time_limit', '/pl', 'Upłynął czas wojny'];
        yield 'Portuguese time limit' => ['time_limit', '/br', 'Tempo da guerra esgotado'];
        foreach ([
            'peace' => ['Peace agreement', 'Zawarcie pokoju', 'Acordo de paz'],
            'surrender' => ['Guild surrendered', 'Poddanie gildii', 'Rendição da guilda'],
            'guild_deleted' => ['Guild dissolution', 'Rozwiązanie gildii', 'Dissolução da guilda'],
            'administrative' => ['Administrative decision', 'Decyzja administracji', 'Decisão administrativa'],
            'future_reason' => ['Unknown reason', 'Nieznany powód', 'Motivo desconhecido'],
        ] as $reason => $labels) {
            foreach (['', '/pl', '/br'] as $index => $prefix) {
                yield $reason.$prefix => [$reason, $prefix, $labels[$index]];
            }
        }
    }

    #[DataProvider('publicEndReasons')]
    public function test_public_agreement_end_reasons_are_human_readable(
        string $reason, string $prefix, string $expected,
    ): void {
        $war = $this->active();
        $war->update(['state' => 'ended', 'outcome' => 'one', 'end_reason' => $reason, 'ended_at' => now(),
            'final_score' => ['one' => 100, 'two' => 0]]);
        $this->get($prefix.'/guilds/'.$this->guilds[1]->id)->assertOk()->assertSee('('.$expected.')')
            ->assertDontSee('('.$reason.')');
    }

    private function declare(bool $unilateral = false): GuildWarAgreement
    {
        return app(ManageGuildWar::class)->declare($this->users[1], $this->guilds[1]->id,
            $this->guilds[2]->id, 7, 100, $unilateral ? 'unilateral' : 'consensual');
    }

    private function warAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));

        return $admin;
    }

    /** Persist an observed source war with the same incarnation as the standard active agreement fixture. */
    private function sourceWar(): GameGuildWar
    {
        return GameGuildWar::query()->create([...$this->scope(), 'external_id' => '77', 'guild_one_id' => '1',
            'guild_two_id' => '2', 'state' => 'active', 'last_sync_run_id' => 1, 'observed_at' => now(),
            'data' => ['name1' => 'Guild 1', 'name2' => 'Guild 2', 'guild_one_id' => '1', 'guild_two_id' => '2',
                'started' => now()->timestamp, 'ended' => 0]]);
    }

    private function active(): GuildWarAgreement
    {
        $war = $this->declare();
        $war->update(['state' => 'active', 'started_at' => now(), 'external_war_id' => '77']);

        return $war;
    }

    private function source(int $side): void
    {
        $this->driver->lifecycle = new GuildLifecycleSnapshotData((string) $side, [[
            'id' => (string) $side, 'name' => 'Leader '.$side, 'account' => (string) $side,
            'rank' => (string) $side, 'role' => 3, 'level' => 30, 'eligible' => true,
        ]], null, false);
    }

    private function publication(int $status): void
    {
        $this->driver->wars = new GameGuildSnapshotData(['wars' => [[
            'external_id' => '77', 'guild_one_id' => '1', 'guild_two_id' => '2',
            'name1' => 'Guild 1', 'name2' => 'Guild 2', 'status' => $status,
            'started' => now()->timestamp, 'ended' => $status === 4 ? now()->timestamp : 0,
        ]], 'kills' => []]);
    }

    /** @return array<string, string> */
    private function scope(): array
    {
        return ['server_key' => 'primary', 'driver_key' => 'guild-test', 'driver_profile' => 'test'];
    }
}
