<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\Notifications\GuildInvitationNotification;
use App\Application\GameGuild\Recruitment\DeliverGuildInvitationMail;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Recruitment\RecordGuildInvitationMail;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Jobs\GameGuild\SendGuildInvitationMail;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildInvitationMail;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildInvitationMailTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $recipient;

    private GameGuild $guild;

    private GameCharacter $leader;

    private GameCharacter $target;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $driver = new FakeGuildDriver;
        $driver->characterRolesByGuild = ['1' => ['42' => 'leader', '43' => 'member']];
        $driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [], 'memberships' => [], 'invites' => []]);
        app(GameDriverRegistry::class)->register('guild-test', fn () => $driver);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->guild = GameGuild::query()->sole();
        $this->sender = User::factory()->create();
        $this->recipient = User::factory()->create();
        foreach ([[$this->sender, '100'], [$this->recipient, '200']] as [$user, $account]) {
            $user->gameAccountLinks()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
                'driver_profile' => 'test', 'external_account_id' => $account, 'status' => 'active']);
        }
        $this->leader = $this->character('42', '100', 'Guild Leader');
        $this->target = $this->character('99', '200', 'Invited Knight');
        Notification::fake();
    }

    public function test_invitation_records_private_mail_and_delivery_is_idempotent(): void
    {
        $this->invite();
        $mail = GuildInvitationMail::query()->sole();
        $this->assertSame($this->recipient->id, $mail->user_id);
        Notification::assertNothingSent();
        Queue::fake();
        $this->artisan('game:guilds:dispatch-invitation-mail')->assertSuccessful();
        Queue::assertPushed(SendGuildInvitationMail::class);
        $delivery = app(DeliverGuildInvitationMail::class);
        $delivery->deliver($mail->id);
        $delivery->deliver($mail->id);
        Notification::assertSentToTimes($this->recipient, GuildInvitationNotification::class, 1);
        Notification::assertNotSentTo($this->sender, GuildInvitationNotification::class);
        Notification::assertSentTo($this->recipient, GuildInvitationNotification::class,
            function (GuildInvitationNotification $notification): bool {
                $message = $notification->toMail($this->recipient);
                $text = implode(' ', $message->introLines);
                $this->assertStringContainsString('Invited Knight', $text);
                $this->assertStringContainsString('Knights', $text);
                $this->assertStringContainsString('Guild Leader', $text);
                $this->assertStringContainsString('Welcome!', $text);
                $this->assertSame(route('account.dashboard'), $message->actionUrl);

                return true;
            });
        $this->assertNotNull($mail->refresh()->sent_at);
        app(RecordGuildInvitationMail::class)->record($this->guild, GuildRecruitmentRequest::query()->sole());
        $this->assertDatabaseCount('guild_invitation_mail_outbox', 1);
    }

    public function test_member_proposal_waits_for_officer_approval_before_recording_mail(): void
    {
        $this->guild->update(['inviter_role' => 'member']);
        $member = $this->character('43', '100', 'Guild Member');
        app(ManageGuildRecruitment::class)->invite($this->sender, $this->guild, $this->target->name,
            'Welcome!', $member->id);
        $request = GuildRecruitmentRequest::query()->sole();
        $this->assertSame('officer_review', $request->state);
        $this->assertDatabaseCount('guild_invitation_mail_outbox', 0);
        app(ManageGuildRecruitment::class)->decide($this->sender, $request, 'approve_invitation');
        $this->assertDatabaseCount('guild_invitation_mail_outbox', 1);
        app(DeliverGuildInvitationMail::class)->deliver(GuildInvitationMail::query()->sole()->id);
        Notification::assertSentToTimes($this->recipient, GuildInvitationNotification::class, 1);
    }

    public function test_unlinked_character_does_not_create_invitation_mail(): void
    {
        $this->recipient->gameAccountLinks()->delete();
        $this->invite();
        $this->assertDatabaseCount('guild_invitation_mail_outbox', 0);
    }

    public function test_application_does_not_create_invitation_mail(): void
    {
        $this->guild->update(['recruitment_mode' => 'open']);
        app(ManageGuildRecruitment::class)->apply($this->recipient, $this->guild, $this->target->id, 'Please accept');
        $this->assertSame('application', GuildRecruitmentRequest::query()->sole()->kind);
        $this->assertDatabaseCount('guild_invitation_mail_outbox', 0);
    }

    public function test_transport_failure_keeps_invitation_and_allows_mail_only_retry(): void
    {
        $this->invite();
        $mail = GuildInvitationMail::query()->sole();
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Injected SMTP failure'));
        try {
            app(DeliverGuildInvitationMail::class)->deliver($mail->id);
            $this->fail('A transport failure did not escape for retry.');
        } catch (TransportException) {
            $this->assertNull($mail->refresh()->sent_at);
            $this->assertNull($mail->discarded_at);
        }
        Notification::fake();
        app(DeliverGuildInvitationMail::class)->deliver($mail->id);
        Notification::assertSentToTimes($this->recipient, GuildInvitationNotification::class, 1);
        $this->assertDatabaseCount('guild_recruitment_requests', 1);
        $this->assertSame('pending', GuildRecruitmentRequest::query()->sole()->state);
    }

    #[DataProvider('obsoleteInvitations')]
    public function test_delivery_discards_obsolete_or_reassigned_invitation(string $condition): void
    {
        $this->invite();
        $request = GuildRecruitmentRequest::query()->sole();
        match ($condition) {
            'cancelled', 'accepted', 'superseded' => $request->update(['state' => $condition]),
            'expired' => $request->update(['expires_at' => now()->subMinute()]),
            'email' => $this->recipient->update(['email' => 'new@example.test']),
            'unlinked' => $this->recipient->gameAccountLinks()->delete(),
            'ownership' => $this->target->update(['external_account_id' => '999']),
            'deletion' => $this->target->forceFill(['deletion_pending' => true])->save(),
            'guild deleted' => $this->guild->update(['deleted_at' => now()]),
            'guild closed' => $this->guild->update(['recruitment_mode' => 'closed']),
            default => $this->fail('Unknown test condition'),
        };
        $mail = GuildInvitationMail::query()->sole();
        app(DeliverGuildInvitationMail::class)->deliver($mail->id);
        Notification::assertNothingSent();
        $this->assertNotNull($mail->refresh()->discarded_at);
    }

    /** @return list<array{string}> */
    public static function obsoleteInvitations(): array
    {
        return [['cancelled'], ['accepted'], ['superseded'], ['expired'], ['email'], ['unlinked'],
            ['ownership'], ['deletion'], ['guild deleted'], ['guild closed']];
    }

    public function test_outer_rollback_removes_invitation_and_mail_together(): void
    {
        try {
            app('db')->connection('app')->transaction(function (): void {
                $this->invite();
                throw new RuntimeException('Abort test transaction');
            });
        } catch (RuntimeException) {
            $this->assertDatabaseCount('guild_invitation_mail_outbox', 0);
            $this->assertDatabaseCount('guild_recruitment_requests', 0);
        }
        Notification::assertNothingSent();
    }

    public function test_duplicate_invitation_is_rejected_without_duplicate_mail(): void
    {
        $this->invite();
        try {
            $this->invite();
            $this->fail('A duplicate invitation was accepted.');
        } catch (GuildActionRejectedException) {
            $this->assertDatabaseCount('guild_invitation_mail_outbox', 1);
        }
    }

    private function invite(): void
    {
        app(ManageGuildRecruitment::class)->invite($this->sender, $this->guild, $this->target->name,
            'Welcome!', $this->leader->id);
    }

    private function character(string $id, string $account, string $name): GameCharacter
    {
        return GameCharacter::query()->create(['server_key' => 'primary', 'driver_key' => 'guild-test',
            'driver_profile' => 'test', 'external_character_id' => $id, 'external_account_id' => $account,
            'name' => $name, 'name_normalized' => mb_strtolower($name), 'level' => 25, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male', 'visible' => true, 'privileged' => false]);
    }
}
