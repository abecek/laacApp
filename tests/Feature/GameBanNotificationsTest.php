<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameBan\DeliverGameBanNotification;
use App\Application\GameBan\FinalizeGameBan;
use App\Application\GameBan\ManageGameAccountBan;
use App\Application\GameBan\Notifications\GameAccountBanNotification;
use App\Application\GameBan\SynchronizeGameAccountBans;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanPendingException;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameDriver\GameSyncStatus;
use App\Jobs\GameBan\SendGameBanNotification;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameBan\GameBanNotification;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBanDriver;
use Tests\TestCase;

class GameBanNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBanDriver $driver;

    private User $user;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Notification::fake();
        $this->seed(AdminRoleSeeder::class);
        config()->set([
            'game-driver.driver' => 'fake-bans', 'game-driver.profile' => 'fake-v1',
            'game-account-bans.sync_enabled' => true, 'game-account-bans.access_mode' => 'read_write',
            'game-account-bans.moderator_character_id' => 99,
        ]);
        $this->driver = new FakeGameBanDriver;
        app(GameDriverRegistry::class)->register('fake-bans', fn (): FakeGameBanDriver => $this->driver);
        $this->user = User::factory()->create(['nickname' => 'Tester', 'email' => 'test@example.com']);
        $this->driver->identity = new GameBanIdentity('42', 'TESTER', 'test@example.com');
        $this->user->gameAccountLinks()->create([
            'server_key' => 'primary', 'driver_key' => 'fake-bans', 'driver_profile' => 'fake-v1',
            'external_account_id' => '42', 'status' => GameAccountLinkStatus::Active, 'credentials_managed' => false,
        ]);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->sole());
    }

    public function test_managed_imposition_records_one_event_and_delivery_is_idempotent(): void
    {
        $this->manage(GameBanAction::Impose, now()->addDays(3)->timestamp);
        Notification::assertNothingSent();
        $event = GameBanNotification::query()->sole();
        $this->assertSame('imposed', $event->event);
        $this->assertSame($this->admin->nickname, $event->moderator_name);
        $operation = GameAccountBanOperation::query()->sole();
        app(FinalizeGameBan::class)->finish($operation, $this->driver->bans['42']);
        $this->sync();
        $this->sync();
        $this->assertDatabaseCount('game_ban_notification_outbox', 1);
        $this->deliverAll();
        $this->deliverAll();
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 1);
        $this->assertNotNull($event->refresh()->sent_at);
        $mail = (new GameAccountBanNotification($event))->toMail($this->user);
        $this->assertSame(route('account.dashboard'), $mail->actionUrl);
        $this->assertContains('Ban reason: Notification test', $mail->introLines);
    }

    public function test_external_ban_and_metadata_changes_do_not_duplicate_the_imposition_notice(): void
    {
        $start = now()->timestamp;
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', $start, 0, '99', 'Moderator');
        $this->sync();
        $this->deliverAll();
        $this->driver->bans['42'] = new GameBanRecord('42', 'Edited', $start, now()->addDay()->timestamp, '99');
        $this->sync();
        $this->sync();
        $this->deliverAll();
        $this->assertDatabaseCount('game_ban_notification_outbox', 2);
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 2);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_unsent_notice_uses_latest_confirmed_expiry_and_escapes_private_text(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $expiry = now()->addHour()->timestamp;
        $this->manage(GameBanAction::Shorten, $expiry);
        $event = GameBanNotification::query()->where('event', 'imposed')->sole();
        $this->assertSame($expiry, $event->expires_at);
        $event->reason = '<script>alert(1)</script>';
        $event->moderator_name = '<b>Moderator</b>';
        $mail = (new GameAccountBanNotification($event))->toMail($this->user);
        $this->assertContains('Ban reason: &lt;script&gt;alert(1)&lt;/script&gt;', $mail->introLines);
        $this->assertContains('Banned by: &lt;b&gt;Moderator&lt;/b&gt;', $mail->introLines);
    }

    public function test_shortening_and_explicit_lift_each_notify_once(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $this->deliverAll();
        $this->manage(GameBanAction::Shorten, now()->addDay()->timestamp);
        $this->sync();
        $this->assertDatabaseCount('game_ban_notification_outbox', 2);
        $this->deliverAll();
        $this->manage(GameBanAction::Lift);
        $this->deliverAll();
        $this->sync();
        $this->assertDatabaseCount('game_ban_notification_outbox', 3);
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 3);
        $event = GameBanNotification::query()->where('event', 'lifted')->sole();
        $this->assertSame($this->admin->nickname, $event->moderator_name);
    }

    public function test_each_distinct_shortening_retains_both_deadlines_and_the_actual_actor(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $firstExpiry = now()->addDays(7)->timestamp;
        $secondExpiry = now()->addDays(3)->timestamp;
        $this->manage(GameBanAction::Shorten, $firstExpiry);
        $this->manage(GameBanAction::Shorten, $secondExpiry);
        $this->sync();
        $this->sync();
        $events = GameBanNotification::query()->where('event', 'shortened')->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame(0, $events[0]->previous_expires_at);
        $this->assertSame($firstExpiry, $events[0]->expires_at);
        $this->assertSame($firstExpiry, $events[1]->previous_expires_at);
        $this->assertSame($secondExpiry, $events[1]->expires_at);
        $mail = (new GameAccountBanNotification($events[0]))->toMail($this->user);
        $this->assertSame('Your game account ban has been shortened', $mail->subject);
        $this->assertContains('Previous expiry: Permanent', $mail->introLines);
        $this->assertContains('New expiry: '.gmdate('Y-m-d H:i:s', $firstExpiry).' UTC', $mail->introLines);
        $this->assertContains('Shortened by: '.$this->admin->nickname, $mail->introLines);
        $this->deliverAll();
        $this->deliverAll();
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 3);
    }

    public function test_external_extension_or_new_ban_is_not_misreported_as_a_shortening(): void
    {
        $start = now()->timestamp;
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', $start, now()->addDay()->timestamp, '99');
        $this->sync();
        $this->driver->bans['42'] = new GameBanRecord('42', 'Extended', $start, now()->addDays(3)->timestamp, '99');
        $this->sync();
        $this->assertSame(0, GameBanNotification::query()->where('event', 'shortened')->count());
        $this->driver->bans['42'] = new GameBanRecord('42', 'New', $start + 1, now()->addHour()->timestamp, '99');
        $this->sync();
        $this->assertSame(0, GameBanNotification::query()->where('event', 'shortened')->count());
        $this->assertSame(2, GameBanNotification::query()->where('event', 'imposed')->count());
    }

    public function test_uncertain_shortening_is_notified_only_after_recovery_once(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $this->driver->loseConfirmation = true;
        try {
            $this->manage(GameBanAction::Shorten, now()->addDay()->timestamp);
            $this->fail('Expected uncertain shortening.');
        } catch (GameBanPendingException) {
            $this->assertSame(0, GameBanNotification::query()->where('event', 'shortened')->count());
        }
        $this->driver->loseConfirmation = false;
        $this->sync();
        $this->sync();
        $this->assertSame(1, GameBanNotification::query()->where('event', 'shortened')->count());
        $this->deliverAll();
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 2);
    }

    public function test_external_early_removal_notifies_once_and_a_later_ban_is_a_new_event(): void
    {
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99');
        $this->sync();
        $this->deliverAll();
        unset($this->driver->bans['42']);
        $this->sync();
        $this->sync();
        $this->deliverAll();
        $this->assertDatabaseCount('game_ban_notification_outbox', 2);
        $this->travel(1)->seconds();
        $this->driver->bans['42'] = new GameBanRecord('42', 'New ban', now()->timestamp, 0, '99');
        $this->sync();
        $this->deliverAll();
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 3);
    }

    public function test_normal_expiration_sends_no_email_even_when_source_deletes_the_row(): void
    {
        $this->manage(GameBanAction::Impose, now()->addHour()->timestamp);
        $this->deliverAll();
        $this->travel(2)->hours();
        unset($this->driver->bans['42']);
        $this->sync();
        $this->deliverAll();
        $this->assertDatabaseCount('game_ban_notification_outbox', 1);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 1);
    }

    public function test_rejected_and_uncertain_writes_do_not_notify_before_confirmation(): void
    {
        config()->set('game-account-bans.access_mode', 'read');
        try {
            $this->manage(GameBanAction::Impose, 0);
            $this->fail('Expected write rejection.');
        } catch (GameBanConflictException) {
            $this->assertDatabaseCount('game_ban_notification_outbox', 0);
        }
        config()->set('game-account-bans.access_mode', 'read_write');
        $this->driver->loseConfirmation = true;
        try {
            $this->manage(GameBanAction::Impose, 0);
            $this->fail('Expected uncertain result.');
        } catch (GameBanPendingException) {
            $this->assertDatabaseCount('game_ban_notification_outbox', 0);
        }
        $this->driver->loseConfirmation = false;
        $this->sync();
        $this->sync();
        $this->deliverAll();
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 1);
    }

    public function test_dry_run_and_unlinked_source_accounts_produce_no_notifications(): void
    {
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99');
        $result = app(SynchronizeGameAccountBans::class)->synchronize(true);
        $this->assertSame(GameSyncStatus::Completed, $result->status);
        $this->assertDatabaseCount('game_ban_notification_outbox', 0);
        $this->user->gameAccountLinks()->delete();
        $this->sync();
        $this->assertDatabaseCount('game_ban_notification_outbox', 0);
    }

    public function test_changed_email_discards_private_mail(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $this->user->update(['email' => 'other@example.com']);
        $this->deliverAll();
        Notification::assertNothingSent();
        $this->assertNotNull(GameBanNotification::query()->sole()->discarded_at);
    }

    public function test_removed_link_does_not_disclose_ban_details(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $this->user->gameAccountLinks()->delete();
        $this->deliverAll();
        Notification::assertNothingSent();
        $this->assertNotNull(GameBanNotification::query()->sole()->discarded_at);
    }

    public function test_deleted_recipient_is_discarded_without_sending(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $this->user->delete();
        $this->deliverAll();
        Notification::assertNothingSent();
        $this->assertNotNull(GameBanNotification::query()->sole()->discarded_at);
    }

    public function test_source_failure_and_repeated_job_execution_do_not_repeat_notifications(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        $event = GameBanNotification::query()->sole();
        $this->driver->unavailable = true;
        $this->assertSame(GameSyncStatus::Failed, app(SynchronizeGameAccountBans::class)->synchronize(false)->status);
        $job = new SendGameBanNotification($event->id);
        $job->handle(app(DeliverGameBanNotification::class));
        $job->handle(app(DeliverGameBanNotification::class));
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 1);
        $this->assertDatabaseCount('game_ban_notification_outbox', 1);
    }

    public function test_already_ended_imposition_is_discarded_before_delivery(): void
    {
        $this->manage(GameBanAction::Impose, now()->addHour()->timestamp);
        $this->travel(2)->hours();
        $this->deliverAll();
        Notification::assertNothingSent();
        $this->assertNotNull(GameBanNotification::query()->sole()->discarded_at);
    }

    public function test_mail_failure_preserves_the_ban_and_pending_event_for_retry(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP unavailable'));
        try {
            $this->deliverAll();
            $this->fail('Expected delivery failure.');
        } catch (RuntimeException) {
            $this->assertNull(GameBanNotification::query()->sole()->sent_at);
            $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
            $this->assertArrayHasKey('42', $this->driver->bans);
        }
        Notification::fake();
        $this->deliverAll();
        Notification::assertSentToTimes($this->user, GameAccountBanNotification::class, 1);
    }

    public function test_event_rolls_back_with_the_local_transaction(): void
    {
        $database = app(DatabaseManager::class)->connection('app');
        $database->beginTransaction();
        try {
            $this->manage(GameBanAction::Impose, 0);
            $this->assertDatabaseCount('game_ban_notification_outbox', 1);
        } finally {
            $database->rollBack();
        }
        $this->assertDatabaseCount('game_ban_notification_outbox', 0);
        Notification::assertNothingSent();
    }

    public function test_existing_controls_are_notified_on_first_sync_and_command_only_queues_mail(): void
    {
        $this->manage(GameBanAction::Impose, 0);
        GameBanNotification::query()->delete();
        $this->sync();
        $event = GameBanNotification::query()->sole();
        Queue::fake();
        $this->artisan('game:bans:dispatch-notifications')->assertSuccessful();
        Queue::assertPushed(SendGameBanNotification::class,
            fn (SendGameBanNotification $job): bool => $job->eventId === $event->id);
        Notification::assertNothingSent();
        $this->assertNull($event->refresh()->sent_at);
    }

    private function manage(GameBanAction $action, ?int $expiry = null): void
    {
        app(ManageGameAccountBan::class)->execute($this->admin, $this->user->refresh(), $action,
            'Notification test', $expiry, ($this->driver->bans['42'] ?? null)?->fingerprint());
    }

    private function sync(): void
    {
        $result = app(SynchronizeGameAccountBans::class)->synchronize(false);
        $this->assertSame(GameSyncStatus::Completed, $result->status);
    }

    private function deliverAll(): void
    {
        foreach (GameBanNotification::query()->get() as $event) {
            app(DeliverGameBanNotification::class)->deliver($event->id);
        }
    }
}
