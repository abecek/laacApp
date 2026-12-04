<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBan\ManageGameAccountBan;
use App\Application\GameBan\SynchronizeGameAccountBans;
use App\Application\GameBridge\ReconcileGameBridgeOperation;
use App\Application\GameCharacter\Moderation\RequestGameCharacterKick;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanPendingException;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameCharacterKickOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GameDriver\FakeGameBanDriver;
use Tests\Support\GameDriver\FakeGameBridgeTransport;
use Tests\TestCase;

class GameBanRuntimeBridgeTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBanDriver $driver;

    private FakeGameBridgeTransport $bridge;

    private User $user;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config()->set(['game-driver.driver' => 'fake-bans', 'game-driver.profile' => 'fake-v1',
            'game-bridge.enabled' => true, 'game-account-bans.write_mode' => 'bridge',
            'game-account-bans.moderator_character_id' => 99]);
        $this->driver = new FakeGameBanDriver;
        $this->bridge = new FakeGameBridgeTransport;
        $this->bridge->profile = 'fake-v1';
        $this->driver->bridge = $this->bridge;
        app(GameDriverRegistry::class)->register('fake-bans', fn () => $this->driver);
        $this->user = User::factory()->create(['nickname' => 'Tester', 'email' => 'test@example.com']);
        $this->driver->identity = new GameBanIdentity('42', 'TESTER', 'test@example.com');
        $this->user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'fake-bans',
            'driver_profile' => 'fake-v1', 'external_account_id' => '42', 'status' => 'active']);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(AdminRole::query()->create(['key' => 'super_admin', 'name' => 'Super Admin']));
    }

    public function test_bridge_mode_persists_one_intent_without_direct_source_writes_or_early_portal_ban(): void
    {
        $this->requestBan();
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_bridge_operations', 1);
        $this->assertSame('pending', GameAccountBanOperation::query()->sole()->state);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertSame(1, $this->bridge->sends);
    }

    public function test_unavailable_bridge_never_falls_back_to_sql_or_records_an_intent(): void
    {
        $this->bridge->stale = true;
        try {
            $this->requestBan();
            $this->fail('A stale consumer must fail preflight.');
        } catch (GameBanConflictException) {
            // Availability is a preflight rejection, never a source write.
        }
        $this->assertSame(0, $this->driver->writes);
        $this->assertDatabaseCount('game_account_ban_operations', 0);
        $this->assertDatabaseCount('game_bridge_operations', 0);
    }

    public function test_progress_proves_source_commit_and_bans_portal_once_before_game_enforcement_finishes(): void
    {
        $this->requestBan();
        $command = GameBridgeOperation::query()->sole();
        $this->sourceBan($command);
        $this->bridge->resultData[$command->id] = ['ban_committed' => 1, 'enforcement' => 'pending'];
        $this->receive($command);
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $version = $this->user->auth_session_version;
        $this->assertSame('completed', GameAccountBanOperation::query()->sole()->state);
        $this->assertSame('pending', GameAccountBanOperation::query()->sole()->enforcement_state);
        $this->assertNull($command->refresh()->finalized_at);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultData[$command->id] = ['ban_committed' => 1,
            'enforcement' => 'completed_with_warning', 'kicked' => 1, 'warnings' => 1];
        $this->receive($command);
        $this->receive($command);
        $this->assertSame($version, $this->user->refresh()->auth_session_version);
        $this->assertSame('completed_with_warning', GameAccountBanOperation::query()->sole()->enforcement_state);
        $this->assertNotNull($command->refresh()->finalized_at);
        $this->assertDatabaseCount('game_ban_notification_outbox', 1);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_full_sync_never_mistakes_an_equal_external_ban_for_a_missing_command_receipt(): void
    {
        $this->requestBan();
        $command = GameBridgeOperation::query()->sole();
        $this->sourceBan($command);
        app(SynchronizeGameAccountBans::class)->synchronize(false);
        $this->assertSame('pending', GameAccountBanOperation::query()->sole()->state);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultData[$command->id] = ['ban_committed' => 0];
        $this->receive($command);
        $this->assertSame('pending', GameAccountBanOperation::query()->sole()->state);
        $this->assertNull($command->refresh()->finalized_at);
    }

    public function test_source_rejection_keeps_portal_active_and_records_a_failed_intent(): void
    {
        $this->requestBan();
        $command = GameBridgeOperation::query()->sole();
        $this->bridge->states[$command->id] = 'rejected';
        $this->bridge->resultCodes[$command->id] = 'account_protected';
        $this->receive($command);
        $this->assertSame('failed', GameAccountBanOperation::query()->sole()->state);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_ban_notification_outbox', 0);
    }

    public function test_lift_is_allowed_after_commit_progress_and_old_enforcement_cannot_reban_the_portal(): void
    {
        $this->requestBan();
        $impose = GameBridgeOperation::query()->sole();
        $this->sourceBan($impose);
        $this->bridge->resultData[$impose->id] = ['ban_committed' => 1, 'enforcement' => 'pending'];
        $this->receive($impose);
        $fingerprint = $this->driver->bans['42']->fingerprint();
        try {
            app(ManageGameAccountBan::class)->execute($this->admin, $this->user->refresh(),
                GameBanAction::Lift, 'Appeal accepted', null, $fingerprint);
        } catch (GameBanPendingException) {
            // Lift is a separate durable command, not a reset of the original runtime intent.
        }
        $lift = GameBridgeOperation::query()->where('operation', 'account.ban.lift.v1')->sole();
        unset($this->driver->bans['42']);
        $this->bridge->states[$lift->id] = 'applied';
        $this->bridge->resultData[$lift->id] = ['ban_committed' => 1, 'enforcement' => 'not_required'];
        $this->receive($lift);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->bridge->states[$impose->id] = 'applied';
        $this->bridge->resultData[$impose->id] = ['ban_committed' => 1, 'enforcement' => 'superseded'];
        $this->receive($impose);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_ban_notification_outbox', 2);
    }

    public function test_manual_kick_is_audited_deduplicated_and_never_teleports_or_bans(): void
    {
        config()->set('game-bridge.character_kick_enabled', true);
        $character = $this->character();
        app(RequestGameCharacterKick::class)->request($this->admin, $this->user, $character, 'Stuck session');
        $command = GameBridgeOperation::query()->sole();
        $payload = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('character.kick.v1', $command->operation);
        $this->assertSame('10', $payload['character_id']);
        $this->assertArrayNotHasKey('teleport', $payload);
        $this->assertArrayNotHasKey('reason', $payload);
        try {
            app(RequestGameCharacterKick::class)->request($this->admin, $this->user, $character, 'Duplicate');
            $this->fail('A pending kick must not be duplicated.');
        } catch (GameBridgeException) {
            $this->assertDatabaseCount('game_character_kick_operations', 1);
        }
        $this->bridge->states[$command->id] = 'applied';
        $this->bridge->resultCodes[$command->id] = 'already_offline';
        $this->receive($command);
        $kick = GameCharacterKickOperation::query()->sole();
        $this->assertSame('skipped', $kick->state);
        $this->assertSame('already_offline', $kick->result_code);
        $this->assertNull($kick->getAttribute('active_character_id'));
        $this->assertDatabaseCount('game_account_ban_operations', 0);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_manual_kick_requires_reason_and_rechecks_protection_ownership_and_scope(): void
    {
        config()->set('game-bridge.character_kick_enabled', true);
        $character = $this->character();
        foreach ([['privileged' => true], ['external_account_id' => '99'], ['driver_profile' => 'other'],
            ['source_missing_at' => now()]] as $changes) {
            $character->forceFill($changes)->save();
            try {
                app(RequestGameCharacterKick::class)->request($this->admin, $this->user, $character, 'Audit reason');
                $this->fail('Invalid targets must not be queued.');
            } catch (GameBridgeException) {
                $this->assertDatabaseCount('game_character_kick_operations', 0);
            }
            $character->forceFill(['privileged' => false, 'external_account_id' => '42',
                'driver_profile' => 'fake-v1', 'source_missing_at' => null])->save();
        }
        $this->expectException(GameBridgeException::class);
        app(RequestGameCharacterKick::class)->request($this->admin, $this->user, $character, '  ');
    }

    public function test_ping_capability_alone_does_not_authorize_ban_or_kick_and_never_falls_back(): void
    {
        $this->bridge->unsupportedOperations = ['account.ban.impose.v1', 'character.kick.v1'];
        try {
            $this->requestBan();
            $this->fail('A fresh ping-only heartbeat cannot authorize ban execution.');
        } catch (GameBanConflictException) {
            $this->assertSame(0, $this->driver->writes);
        }
        config()->set('game-bridge.character_kick_enabled', true);
        try {
            app(RequestGameCharacterKick::class)->request($this->admin, $this->user, $this->character(), 'Audit');
            $this->fail('A kick requires its own source capability.');
        } catch (GameBridgeException) {
            $this->assertDatabaseCount('game_bridge_operations', 0);
        }
    }

    public function test_shortening_uses_the_bridge_and_notifies_once_after_source_confirmation(): void
    {
        $this->requestBan();
        $impose = GameBridgeOperation::query()->sole();
        $this->sourceBan($impose);
        $this->bridge->resultData[$impose->id] = ['ban_committed' => 1, 'enforcement' => 'pending'];
        $this->receive($impose);
        $fingerprint = $this->driver->bans['42']->fingerprint();
        try {
            app(ManageGameAccountBan::class)->execute($this->admin, $this->user->refresh(),
                GameBanAction::Shorten, 'Reduced on appeal', now()->addDay()->timestamp, $fingerprint);
        } catch (GameBanPendingException) {
            // No PHP source write is allowed for this accepted bridge intent.
        }
        $shorten = GameBridgeOperation::query()->where('operation', 'account.ban.shorten.v1')->sole();
        $this->sourceBan($shorten);
        $this->bridge->states[$shorten->id] = 'applied';
        $this->bridge->resultData[$shorten->id] = ['ban_committed' => 1, 'enforcement' => 'not_required'];
        $this->receive($shorten);
        $this->receive($shorten);
        $this->assertSame('completed', GameAccountBanOperation::query()->where('action', 'shorten')->sole()->state);
        $this->assertDatabaseCount('game_ban_notification_outbox', 2);
        $this->assertSame(0, $this->driver->writes);
    }

    /** Publish only source data explicitly prepared by the test, never through the PHP writer. */
    private function sourceBan(GameBridgeOperation $command): void
    {
        $after = json_decode($command->payload, true, flags: JSON_THROW_ON_ERROR)['after'];
        $this->driver->bans['42'] = new GameBanRecord('42', $after['reason'], $after['banned_at'],
            $after['expires_at'], $after['banned_by']);
    }

    private function receive(GameBridgeOperation $command): void
    {
        app(ReconcileGameBridgeOperation::class)->run($command->refresh());
    }

    private function character(): GameCharacter
    {
        return GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'fake-bans',
            'driver_profile' => 'fake-v1', 'external_character_id' => '10', 'external_account_id' => '42',
            'name' => 'Test Knight', 'name_normalized' => 'test knight', 'level' => 8, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
    }

    /** Drive the same admin use case used by the existing Ban User action. */
    private function requestBan(): void
    {
        try {
            app(ManageGameAccountBan::class)->execute($this->admin, $this->user,
                GameBanAction::Impose, 'Runtime test', now()->addDays(3)->timestamp);
        } catch (GameBanPendingException) {
            // Durable asynchronous acceptance is deliberately not a claimed completed ban.
        }
    }
}
