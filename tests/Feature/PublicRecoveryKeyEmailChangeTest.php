<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\Notifications\RecoveryKeyEmailChangedNewNotification;
use App\Application\Account\Notifications\RecoveryKeyEmailChangedOldNotification;
use App\Application\Auth\CreateEmailVerificationToken;
use App\Application\Auth\Notifications\PublicUserEmailVerificationNotification;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Livewire\Public\Auth\RecoveryKeyEmailChangeForm;
use App\Livewire\Public\Support\GuestSupportTicketThread;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Auth\UserRecoveryKeyEmailChange;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketGuestAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PublicRecoveryKeyEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private const string RECOVERY_KEY = 'ABCD-2345-EFGH-6789-JKLM-2NPQ';

    public function test_login_page_links_to_recovery_key_email_change_flow(): void
    {
        $this->withoutVite();

        $this->get(route('login.show'))
            ->assertOk()
            ->assertSee('Use recovery key to change it.')
            ->assertSee(route('recovery-key.email-change.show'), false);

        $this->get(route('recovery-key.email-change.show'))
            ->assertOk()
            ->assertDontSee('Account email or nickname')
            ->assertSee('maxlength="29"', false)
            ->assertSee('Recovery key')
            ->assertDontSee('CAPTCHA Placeholder')
            ->assertDontSee('challenges.cloudflare.com');
    }

    public function test_recovery_key_can_change_email_without_creating_security_ticket(): void
    {
        Notification::fake();
        $oldEmail = 'old-recovery-email@example.com';
        $newEmail = 'new-recovery-email@example.com';
        $user = $this->activeUser([
            'email' => $oldEmail,
            'nickname' => 'RecoveryEmailKnight',
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_generated_at' => now()->subDay(),
            'recovery_key_last_used_at' => null,
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', strtolower(self::RECOVERY_KEY))
            ->set('newEmail', $newEmail)
            ->set('newEmailConfirmation', $newEmail)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('Email address changed.');

        $user->refresh();
        $this->assertSame($newEmail, $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($user->getAttribute('recovery_key_last_used_at'));

        $emailChange = UserRecoveryKeyEmailChange::query()->firstOrFail();
        $changedAt = $emailChange->changed_at;
        $this->assertSame($user->getKey(), $emailChange->user_id);
        $this->assertSame($oldEmail, $emailChange->old_email);
        $this->assertSame($newEmail, $emailChange->new_email);
        $this->assertNull($emailChange->support_ticket_id);
        $this->assertInstanceOf(Carbon::class, $changedAt);
        $this->assertSame(1, UserEmailVerificationToken::query()->where('user_id', $user->getKey())->count());
        $this->assertSame(0, SupportTicket::query()->count());
        $this->assertSame(0, SupportTicketGuestAccessToken::query()->count());

        Notification::assertSentTo($user, RecoveryKeyEmailChangedNewNotification::class);
        Notification::assertSentTo($user, PublicUserEmailVerificationNotification::class);
        $reportUrl = $this->assertOldMailboxReportNotificationSent();

        $this->get($reportUrl)
            ->assertOk()
            ->assertSee('Report Email Change')
            ->assertSee($oldEmail)
            ->assertSee($newEmail)
            ->assertSee($changedAt->format('Y-m-d H:i:s T'));
    }

    public function test_old_mailbox_report_link_creates_recovery_key_email_change_security_ticket(): void
    {
        Notification::fake();
        $oldEmail = 'reported-old-recovery-email@example.com';
        $newEmail = 'reported-new-recovery-email@example.com';
        $user = $this->activeUser([
            'email' => $oldEmail,
            'nickname' => 'ReportedRecoveryEmail',
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_generated_at' => now()->subDay(),
            'recovery_key_last_used_at' => null,
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', $newEmail)
            ->set('newEmailConfirmation', $newEmail)
            ->call('submit')
            ->assertHasNoErrors();

        $reportUrl = $this->assertOldMailboxReportNotificationSent();

        $this->post($reportUrl)
            ->assertRedirect();

        $emailChange = UserRecoveryKeyEmailChange::query()->firstOrFail();
        $ticket = SupportTicket::query()->firstOrFail();
        $this->assertSame($ticket->getKey(), $emailChange->refresh()->support_ticket_id);
        $this->assertNotNull($emailChange->reported_at);
        $this->assertSame($user->getKey(), $ticket->public_user_id);
        $this->assertSame(SupportTicketPublicAccessMode::ExternalSecurityReporter, $ticket->public_access_mode);
        $this->assertSame(SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity, $ticket->category);
        $this->assertSame($oldEmail, $ticket->getRawOriginal('contact_email'));

        $messageBody = (string) $ticket->firstMessage()->firstOrFail()->body;
        $this->assertStringContainsString('Previous email: '.$oldEmail, $messageBody);
        $this->assertStringContainsString('New email: '.$newEmail, $messageBody);
        $this->assertStringNotContainsString(self::RECOVERY_KEY, $messageBody);
        $this->assertSame(1, SupportTicketGuestAccessToken::query()->where('support_ticket_id', $ticket->getKey())->count());

        $this->get($reportUrl)
            ->assertRedirect();
        $this->assertSame(1, SupportTicket::query()->count());
        $this->assertSame(1, SupportTicketGuestAccessToken::query()->where('support_ticket_id', $ticket->getKey())->count());

        $guestToken = SupportTicketGuestAccessToken::query()
            ->where('support_ticket_id', $ticket->getKey())
            ->firstOrFail();
        $rawToken = app(SupportGuestThreadAccessManager::class)->issueExternalAccessForTicket($ticket)->rawToken;

        $this->assertSame($ticket->getKey(), $guestToken->support_ticket_id);
        $this->get(route('support.thread.show', [
            'ticket' => $ticket,
            'token' => $rawToken,
        ]))
            ->assertOk()
            ->assertSee('Recovery key email change was not requested by account owner');

        Livewire::test(GuestSupportTicketThread::class, [
            'ticketId' => $ticket->getKey(),
            'threadToken' => $rawToken,
        ])
            ->set('replyBody', 'This was not me. Please secure the account.')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSee('Reply added.');

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => SupportMessageAuthorType::ExternalSecurityReporter->value,
            'body' => 'This was not me. Please secure the account.',
        ]);
    }

    public function test_old_mailbox_report_link_detaches_session_after_email_change(): void
    {
        Notification::fake();
        $user = $this->activeUser([
            'email' => 'session-old-recovery-email@example.com',
            'nickname' => 'SessionRecoveryEmail',
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_generated_at' => now()->subDay(),
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', 'session-new-recovery-email@example.com')
            ->set('newEmailConfirmation', 'session-new-recovery-email@example.com')
            ->call('submit')
            ->assertHasNoErrors();

        $reportUrl = $this->assertOldMailboxReportNotificationSent();
        $user->refresh();

        $this->actingAs($user)
            ->get($reportUrl)
            ->assertOk()
            ->assertSee('Report Email Change')
            ->assertSessionMissing('error');

        $this->assertGuest();

        $this->actingAs($user)
            ->post($reportUrl)
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertGuest();
        $this->assertSame(SupportTicketPublicAccessMode::ExternalSecurityReporter, $ticket->public_access_mode);
    }

    public function test_recovery_key_email_change_rejects_invalid_recovery_key(): void
    {
        Notification::fake();
        $user = $this->activeUser([
            'email' => 'unchanged-recovery-email@example.com',
            'nickname' => 'UnchangedRecoveryEmail',
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_generated_at' => now()->subDay(),
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', 'ZZZZ-ZZZZ-ZZZZ-ZZZZ-ZZZZ-ZZZZ')
            ->set('newEmail', 'should-not-apply@example.com')
            ->set('newEmailConfirmation', 'should-not-apply@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey']);

        $this->assertSame('unchanged-recovery-email@example.com', $user->refresh()->email);
        $this->assertNull($user->getAttribute('recovery_key_last_used_at'));
        $this->assertSame(0, SupportTicket::query()->count());
        Notification::assertNothingSent();
    }

    public function test_recovery_key_email_change_explains_pending_recovery_key_is_not_active_yet(): void
    {
        Notification::fake();
        $pendingRecoveryKey = 'WXYZ-2345-EFGH-6789-JKLM-2NPQ';
        $activatesAt = now()->addDays(2)->setSeconds(0);
        $user = $this->activeUser([
            'email' => 'pending-key-recovery-email@example.com',
            'nickname' => 'PendingKeyRecoveryEmail',
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_generated_at' => now()->subDay(),
        ]);
        UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'new_recovery_key_hash' => Hash::make($pendingRecoveryKey),
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => $activatesAt,
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', $pendingRecoveryKey)
            ->set('newEmail', 'pending-key-new-email@example.com')
            ->set('newEmailConfirmation', 'pending-key-new-email@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey'])
            ->assertSee('This recovery key is not active yet.')
            ->assertSee($activatesAt->format('Y-m-d H:i:s T'));

        $this->assertSame('pending-key-recovery-email@example.com', $user->refresh()->email);
        $this->assertSame(0, UserRecoveryKeyEmailChange::query()->count());
        Notification::assertNothingSent();
    }

    public function test_recovery_key_email_change_respects_usage_cooldown(): void
    {
        Notification::fake();
        config()->set('accounts.recovery_key.usage_cooldown_days', 3);
        $user = $this->activeUser([
            'email' => 'cooldown-recovery-email@example.com',
            'nickname' => 'CooldownRecoveryEmail',
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_generated_at' => now()->subDays(10),
            'recovery_key_last_used_at' => now()->subDay(),
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', 'cooldown-new-recovery-email@example.com')
            ->set('newEmailConfirmation', 'cooldown-new-recovery-email@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey'])
            ->assertSee('This recovery key was used recently.');

        $this->assertSame('cooldown-recovery-email@example.com', $user->refresh()->email);
        $this->assertSame(0, SupportTicket::query()->count());
        Notification::assertNothingSent();
    }

    public function test_active_user_can_verify_new_email_after_recovery_key_email_change(): void
    {
        $user = $this->activeUser([
            'email' => 'verify-new-email@example.com',
            'email_verified_at' => null,
        ]);
        $createdToken = $this->app
            ->make(CreateEmailVerificationToken::class)
            ->create($user);

        $this->get(route('verification.verify', [
            'user' => $user->getKey(),
            'token' => $createdToken->rawToken,
        ]))
            ->assertOk()
            ->assertSee('Email Verified');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create([
            'status' => PublicUserStatus::Active,
            'email_verified_at' => now(),
            ...$overrides,
        ]);
    }

    private function assertOldMailboxReportNotificationSent(): string
    {
        $reportUrl = null;

        Notification::assertSentOnDemand(
            RecoveryKeyEmailChangedOldNotification::class,
            function (RecoveryKeyEmailChangedOldNotification $notification) use (&$reportUrl): bool {
                $mail = $notification->toMail((object) []);
                $reportUrl = $mail->actionUrl;

                return $mail->actionText === 'This was not me' &&
                    is_string($reportUrl) &&
                    str_contains($reportUrl, '/recovery-key/email-change/');
            },
        );

        $this->assertIsString($reportUrl);

        return $reportUrl;
    }
}
