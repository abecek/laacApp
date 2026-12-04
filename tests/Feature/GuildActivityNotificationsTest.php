<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBridge\ReadGameBridgeMetrics;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Activity\PublishGuildActivity;
use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Lifecycle\GuildLifecycleIntents;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Settings\ManageGuildSettings;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildActivity;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildActivityNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private GameGuild $guild;

    private User $user;

    private GameCharacter $leader;

    private FakeGameBridgeTransport $bridge;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test',
            'game-bridge.enabled' => true]);
        $driver = new FakeGuildDriver;
        $driver->bridge = $this->bridge = new FakeGameBridgeTransport;
        $driver->characterRoles = ['42' => 'leader', '43' => 'member'];
        $driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->user = User::factory()->create();
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_account_id' => '100', 'status' => 'active']);
        $this->leader = $this->character('42', '100', 'Leader Knight');
        $this->character('43', '100', 'Member Knight');
        $this->character('99', '200', 'Target Knight');
    }

    public function test_settings_coalesce_values_use_current_character_and_do_not_require_a_live_bridge(): void
    {
        $this->bridge->stale = true;
        $this->settings();
        $notice = GuildActivity::query()->sole();
        $this->assertSame('Leader Knight', $notice->payload['actor']);
        $this->assertStringContainsString('Invitation only -> Open', $notice->payload['details']);
        $this->assertStringContainsString('1 -> 20', $notice->payload['details']);
        $this->assertStringContainsString('No -> Yes', $notice->payload['details']);
        $this->assertSame(0, $this->bridge->sends);
        $this->assertSame('open', $this->guild->refresh()->recruitment_mode);
        $this->expectException(GameBridgeException::class);
        app(PublishGuildActivity::class)->publish($notice->id);
    }

    public function test_description_only_edit_and_noop_settings_do_not_announce(): void
    {
        $input = $this->guild->only(['recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required']);
        app(ManageGuildSettings::class)->update($this->user, $this->guild, [...$input, 'description' => 'Story']);
        $this->assertDatabaseCount('guild_activity_outbox', 0);
    }

    public function test_regular_alt_cannot_be_used_as_the_leader_actor(): void
    {
        $member = GameCharacter::query()->where('external_character_id', '43')->sole();
        try {
            app(ManageGuildSettings::class)->update($this->user, $this->guild,
                ['recruitment_mode' => 'open', 'inviter_role' => 'member', 'minimum_level' => 20,
                    'premium_required' => true], $member->id);
            $this->fail('A regular alt inherited leader privileges.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('guild_activity_outbox', 0);
            $this->assertSame('invitation_only', $this->guild->refresh()->recruitment_mode);
        }
    }

    public function test_rollback_removes_the_business_change_and_notice(): void
    {
        try {
            $this->app['db']->connection('app')->transaction(function (): void {
                $this->settings();
                throw new RuntimeException('Rollback');
            });
        } catch (RuntimeException) {
            $this->assertDatabaseCount('guild_activity_outbox', 0);
            $this->assertSame('invitation_only', $this->guild->refresh()->recruitment_mode);
        }
    }

    public function test_invitation_proposals_wait_for_approval_and_repeated_recording_does_not_duplicate(): void
    {
        $this->guild->update(['inviter_role' => 'member']);
        $member = GameCharacter::query()->where('external_character_id', '43')->sole();
        app(ManageGuildRecruitment::class)->invite($this->user, $this->guild, 'Target Knight', '', $member->id);
        $this->assertDatabaseCount('guild_activity_outbox', 0);
        $request = GuildRecruitmentRequest::query()->sole();
        app(ManageGuildRecruitment::class)->decide($this->user, $request, 'approve_invitation');
        app(RecordGuildActivity::class)->invitation($this->guild, $request->refresh());
        $notice = GuildActivity::query()->sole();
        $this->assertSame('Member Knight', $notice->payload['actor']);
        $this->assertSame('Target Knight', $notice->payload['character']);
    }

    public function test_publication_and_reconciliation_reuse_one_command_without_a_business_write(): void
    {
        $this->settings();
        $notice = GuildActivity::query()->sole();
        $publisher = app(PublishGuildActivity::class);
        $publisher->publish($notice->id);
        $command = GameBridgeOperation::query()->sole();
        $publisher->publish($notice->id);
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertSame('guild.activity.v1', $command->operation);
        $this->assertSame(1, $this->bridge->sends);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'attempted';
        app(ReconcileGameBridgeOperation::class)->run($command);
        $this->assertNotNull($notice->refresh()->finished_at);
        $publisher->publish($notice->id);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_outage_recovers_without_new_settings_and_expired_notices_are_discarded(): void
    {
        $this->settings();
        $notice = GuildActivity::query()->sole();
        $this->bridge->stale = true;
        $this->artisan('game:guilds:dispatch-activity')->assertSuccessful();
        $this->assertNull($notice->refresh()->bridge_operation_id);
        $this->bridge->stale = false;
        $this->artisan('game:guilds:dispatch-activity')->assertSuccessful();
        $this->assertNotNull($notice->refresh()->bridge_operation_id);
        $expired = $notice->replicate();
        $expired->fill(['event_key' => 'old', 'bridge_operation_id' => null,
            'payload' => [...$notice->payload, 'occurred_at' => (string) (time() - 4000)]])->save();
        app(PublishGuildActivity::class)->publish($expired->id);
        $this->assertSame('obsolete', $expired->refresh()->result_code);
        $this->assertDatabaseCount('game_bridge_operations', 1);
    }

    #[DataProvider('lifecycleEvents')]
    public function test_lifecycle_notices_have_stable_distinct_event_identity(
        string $action, string $mode, string $transition, ?string $event,
    ): void {
        $intent = GuildLifecycleOperation::query()->create(['guild_id' => $this->guild->id,
            'action' => $action, 'mode' => $mode, 'state' => 'waiting', 'expected_owner' => '42',
            'evidence' => ['private' => 'Never broadcast'], 'due_at' => now()->addDay()]);
        $recorder = app(GuildLifecycleIntents::class);
        $recorder->audit($this->guild, $intent, $transition);
        $recorder->audit($this->guild, $intent, $transition);
        if ($event === null) {
            $this->assertDatabaseCount('guild_activity_outbox', 0);
        } else {
            $notice = GuildActivity::query()->sole();
            $this->assertSame($event, $notice->payload['event']);
            $this->assertStringNotContainsString('Never broadcast', json_encode($notice->payload));
        }
    }

    /** @return list<array{string, string, string, string|null}> */
    public static function lifecycleEvents(): array
    {
        return [['dissolve', 'user', 'requested', 'dissolution_scheduled'],
            ['dissolve', 'user', 'cancelled', 'dissolution_cancelled'],
            ['transfer', 'system', 'requested', 'succession_pending'],
            ['transfer', 'system', 'attention', 'succession_attention'],
            ['transfer', 'user', 'completed', null], ['transfer', 'system', 'completed', null]];
    }

    public function test_completed_succession_does_not_publish_stale_waiting_or_attention_notices(): void
    {
        $intent = GuildLifecycleOperation::query()->create(['guild_id' => $this->guild->id,
            'action' => 'transfer', 'mode' => 'system', 'state' => 'completed', 'expected_owner' => '42',
            'evidence' => []]);
        foreach (['requested', 'attention'] as $transition) {
            app(GuildLifecycleIntents::class)->audit($this->guild, $intent, $transition);
        }
        foreach (GuildActivity::query()->get() as $notice) {
            app(PublishGuildActivity::class)->publish($notice->id);
            $this->assertSame('obsolete', $notice->refresh()->result_code);
        }
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_unpublished_settings_coalesce_and_a_return_to_origin_is_silent(): void
    {
        $before = $this->guild->only(['recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required']);
        $this->settings();
        $notice = GuildActivity::query()->sole();
        app(ManageGuildSettings::class)->update($this->user, $this->guild, [...$before, 'minimum_level' => 30]);
        $this->assertDatabaseCount('guild_activity_outbox', 1);
        $this->assertStringContainsString('1 -> 30', $notice->refresh()->payload['details']);
        app(ManageGuildSettings::class)->update($this->user, $this->guild, $before);
        $this->assertSame('coalesced_noop', $notice->refresh()->result_code);
        $this->assertNotNull($notice->finished_at);
    }

    public function test_metrics_distinguish_missing_stale_invalid_and_current_samples(): void
    {
        $reader = app(ReadGameBridgeMetrics::class);
        $this->assertStringContainsString('unavailable', $reader->read());
        $data = array_fill_keys(['pending', 'security', 'business', 'notifications', 'oldest_seconds', 'expired',
            'attempts', 'applied_last_60s', 'rejected_last_60s', 'tick_avg_ms', 'tick_max_ms',
            'handler_avg_ms', 'handler_max_ms', 'exhausted', 'interval_max_ms'], 0);
        $this->bridge->metricsData = [...$data, 'checked_at' => time() - 200];
        $this->assertStringContainsString('stale', $reader->read());
        $this->bridge->metricsData = [...$data, 'checked_at' => time(), 'pending' => -1];
        $this->assertStringContainsString('malformed', $reader->read());
        $this->bridge->metricsData = [...$data, 'checked_at' => time(), 'pending' => 10];
        $this->assertStringContainsString('pending=10', $reader->read());
    }

    public function test_issued_settings_payload_is_never_coalesced_or_rewritten(): void
    {
        $this->settings();
        $notice = GuildActivity::query()->sole();
        app(PublishGuildActivity::class)->publish($notice->id);
        $command = GameBridgeOperation::query()->sole();
        $original = $command->payload;
        $input = $this->guild->refresh()->only([
            'recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required']);
        app(ManageGuildSettings::class)->update($this->user, $this->guild, [...$input, 'minimum_level' => 30]);
        $this->assertDatabaseCount('guild_activity_outbox', 2);
        $this->assertSame($original, $command->refresh()->payload);
        $this->assertSame(hash('sha256', $original), $command->payload_hash);
    }

    public function test_backlog_cap_retires_only_unissued_notices_and_does_not_merge_different_authors(): void
    {
        config()->set('game-guilds.notification_backlog', 2);
        foreach ([1, 2, 3] as $index) {
            $before = $this->guild->only(['recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required']);
            $this->guild->update(['minimum_level' => 20 + $index]);
            app(RecordGuildActivity::class)->settings($this->guild, 'change-'.$index, 'Actor '.$index, $before);
        }
        $this->assertSame(2, GuildActivity::query()->whereNull('finished_at')->count());
        $this->assertDatabaseHas('guild_activity_outbox', ['result_code' => 'backlog_limit']);
        $this->assertSame('Actor 3', GuildActivity::query()->latest('id')->firstOrFail()->payload['actor']);
    }

    /** Change multiple fields through the real authorization/transaction boundary. */
    private function settings(): void
    {
        app(ManageGuildSettings::class)->update($this->user, $this->guild,
            ['recruitment_mode' => 'open', 'inviter_role' => 'member', 'minimum_level' => 20,
                'premium_required' => true], $this->leader->id);
    }

    /** Seed scoped projection identities without assuming they are guild members. */
    private function character(string $id, string $account, string $name): GameCharacter
    {
        return GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => $id, 'external_account_id' => $account,
            'name' => $name, 'name_normalized' => mb_strtolower($name), 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
    }
}
