<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RecoveryKeyLookupDigester;
use App\Application\Account\RequestEmailChangeWithRecoveryKey;
use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\ConfirmPublicUserEmailChange;
use App\Application\Auth\Notifications\PublicEmailChangeConfirmationNotification;
use App\Application\Auth\Notifications\PublicEmailChangedNewNotification;
use App\Application\Auth\Notifications\PublicEmailChangedOldNotification;
use App\Application\Auth\Notifications\PublicEmailChangeSecurityNotification;
use App\Application\Auth\RequestPublicUserEmailChange;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Livewire\Public\Account\EmailChangeForm;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class PublicEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private string $accountLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('accounts.email_change.enabled', true);
        $this->accountLogPath = storage_path('logs/testing-email-change-accounts.log');
        config()->set('logging.channels.accounts.path', $this->accountLogPath);
        Log::forgetChannel('accounts');

        if (file_exists($this->accountLogPath)) {
            unlink($this->accountLogPath);
        }
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('accounts');

        if (file_exists($this->accountLogPath)) {
            unlink($this->accountLogPath);
        }

        parent::tearDown();
    }

    public function test_security_page_links_to_email_change_and_feature_can_be_disabled(): void
    {
        $this->withoutVite();
        $user = $this->activeUser();
        $this->actingAs($user);

        $this->get(route('account.security'))
            ->assertOk()
            ->assertSee('Change Email')
            ->assertSee(route('account.email.edit'), false)
            ->assertDontSee('Change Email placeholder');

        config()->set('accounts.email_change.enabled', false);

        $this->get(route('account.security'))
            ->assertOk()
            ->assertDontSee('Change Email')
            ->assertDontSee(route('account.email.edit'), false);

        $this->get(route('account.email.edit'))
            ->assertOk()
            ->assertSee('Email changes are disabled by application configuration.')
            ->assertSee('data-public-back-link', false)
            ->assertSee('href="'.route('account.security').'"', false);

        $this->expectException(ValidationException::class);
        $this->createRequest($user, 'disabled@example.com');
    }

    public function test_polish_email_change_localizes_form_validation_and_pending_state(): void
    {
        $this->withoutVite();
        Notification::fake();
        $user = $this->activeUser();
        $this->actingAs($user)->get('/pl/account/security/email')->assertOk()
            ->assertSee('Zmień adres e-mail')
            ->assertSee('Potwierdź nowy adres e-mail')
            ->assertSee('Wyślij potwierdzenie')
            ->assertDontSee('Send Confirmation');

        app()->setLocale('pl');
        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'invalid')
            ->call('requestChange')
            ->assertSee('Wpisz prawidłowy adres e-mail w polu „nowy adres e-mail”.');

        $this->createRequest($user, 'new-pending@example.com');
        $this->get('/pl/account/security/email')->assertOk()
            ->assertSee('Zmiana adresu na new-pending@example.com oczekuje na potwierdzenie.')
            ->assertSee('Anuluj zmianę e-maila');
    }

    public function test_authenticated_request_keeps_current_email_and_notifies_both_mailboxes(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'current@example.com']);
        $this->actingAs($user);

        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'new@example.com')
            ->set('newEmailConfirmation', 'new@example.com')
            ->set('currentPassword', 'CurrentPassword123!')
            ->call('requestChange')
            ->assertHasNoErrors()
            ->assertSee('Your current email remains active');

        $user->refresh();
        $changeRequest = UserEmailChangeRequest::query()->where('user_id', $user->getKey())->sole();

        $this->assertSame('current@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(EmailChangeMethod::AccountAction, $changeRequest->method);
        $this->assertSame(EmailChangeRequestStatus::Pending, $changeRequest->status);
        $this->assertSame('new@example.com', $changeRequest->new_email);
        $this->assertSame(64, strlen($changeRequest->confirmation_token_hash));
        $this->assertSame(64, strlen($changeRequest->security_token_hash));
        Notification::assertSentOnDemand(PublicEmailChangeConfirmationNotification::class);
        Notification::assertSentOnDemand(PublicEmailChangeSecurityNotification::class);

        $this->get(route('account.security'))
            ->assertOk()
            ->assertSee('Email Change History')
            ->assertSee('Account action')
            ->assertSee('Pending')
            ->assertSee('new@example.com');
    }

    public function test_initial_notification_failure_cancels_request_without_changing_identity(): void
    {
        $user = $this->activeUser(['email' => 'delivery-current@example.com']);
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated mail transport failure.'));

        try {
            $this->createRequest($user, 'delivery-new@example.com');
            $this->fail('A failed initial notification must fail the request action.');
        } catch (RuntimeException) {
            // Expected: the UI can report that no usable request was created.
        }

        $request = UserEmailChangeRequest::query()->sole();
        $this->assertSame('delivery-current@example.com', $user->refresh()->email);
        $this->assertSame(EmailChangeRequestStatus::Cancelled, $request->status);
        $this->assertNotNull($request->cancelled_at);
    }

    public function test_account_dashboard_shows_only_an_unexpired_pending_email_change(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'current@example.com']);
        $this->actingAs($user);
        $created = $this->createRequest($user, 'pending@example.com');

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('current@example.com')
            ->assertSee('Email change')
            ->assertSee('Change pending')
            ->assertSee('New email')
            ->assertSee('pending@example.com')
            ->assertSee('Confirmation expires at '.$created->request->expires_at->format('Y-m-d H:i:s T'));

        $created->request->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('current@example.com')
            ->assertDontSee('pending@example.com')
            ->assertDontSee('Confirmation expires at');
    }

    public function test_email_change_request_can_require_turnstile_and_is_rate_limited(): void
    {
        Notification::fake();
        Http::fake();
        config()->set('human-challenge.provider', 'turnstile');
        config()->set('human-challenge.protected_purposes', ['email-change-request']);
        config()->set('human-challenge.turnstile.site_key', 'public-site-key');
        config()->set('human-challenge.turnstile.secret_key', 'private-secret-key');
        config()->set('accounts.email_change.request_limit_per_period', 1);
        $user = $this->activeUser();
        $this->actingAs($user);

        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'turnstile@example.com')
            ->set('newEmailConfirmation', 'turnstile@example.com')
            ->set('currentPassword', 'CurrentPassword123!')
            ->call('requestChange')
            ->assertHasErrors(['humanChallengeToken'])
            ->assertSet('currentPassword', '');

        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'turnstile@example.com')
            ->set('newEmailConfirmation', 'turnstile@example.com')
            ->set('currentPassword', 'CurrentPassword123!')
            ->call('requestChange')
            ->assertSee('Too many attempts');

        $this->assertDatabaseCount('user_email_change_requests', 0);
        Http::assertNothingSent();
    }

    public function test_pending_request_does_not_expire_sessions_before_confirmation(): void
    {
        Notification::fake();
        $user = $this->activeUser();
        $oldPasswordHash = (string) $user->password;
        $this->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => 0,
            'password_hash_web' => $oldPasswordHash,
        ])->actingAs($user);

        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'session-change@example.com')
            ->set('newEmailConfirmation', 'session-change@example.com')
            ->set('currentPassword', 'CurrentPassword123!')
            ->call('requestChange')
            ->assertHasNoErrors();

        $newPasswordHash = (string) $user->refresh()->password;
        $this->assertSame($oldPasswordHash, $newPasswordHash);
        $this->assertTrue(Hash::check('CurrentPassword123!', $newPasswordHash));

        $this->get(route('account.dashboard'))->assertOk();
    }

    public function test_request_rejects_wrong_password_existing_email_and_another_pending_request(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'current@example.com']);
        $this->activeUser(['email' => 'occupied@example.com']);
        $this->actingAs($user);

        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'new@example.com')
            ->set('newEmailConfirmation', 'new@example.com')
            ->set('currentPassword', 'WrongPassword123!')
            ->call('requestChange')
            ->assertSee('The current password is invalid.');

        Livewire::test(EmailChangeForm::class)
            ->set('newEmail', 'occupied@example.com')
            ->set('newEmailConfirmation', 'occupied@example.com')
            ->set('currentPassword', 'CurrentPassword123!')
            ->call('requestChange')
            ->assertHasErrors(['newEmail']);

        $this->createRequest($user, 'first-new@example.com');

        try {
            $this->createRequest($user, 'second-new@example.com');
            $this->fail('A second pending email change should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('newEmail', $exception->errors());
        }
    }

    public function test_get_does_not_mutate_and_post_confirms_new_verified_email(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'old@example.com']);
        UserPasswordResetToken::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', 'active-reset'),
            'expires_at' => now()->addHour(),
        ]);
        UserPasswordChangeToken::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', 'active-change'),
            'new_password_hash' => Hash::make('ReplacementPassword123!'),
            'expires_at' => now()->addHour(),
        ]);
        $createdRequest = $this->createRequest($user, 'verified-new@example.com');

        $this->get(route('account.email.confirm.show', [
            $createdRequest->request,
            $createdRequest->confirmationToken,
        ]))
            ->assertOk()
            ->assertSee('Confirm Email Change');

        $this->assertSame('old@example.com', $user->refresh()->email);
        $this->assertSame(EmailChangeRequestStatus::Pending, $createdRequest->request->refresh()->status);

        $this->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => 0,
            'password_hash_web' => (string) $user->password,
        ])->actingAs($user);

        $this->post(route('account.email.confirm', [
            $createdRequest->request,
            $createdRequest->confirmationToken,
        ]))
            ->assertOk()
            ->assertSee('account email has been changed and verified');

        $this->assertGuest();
        $this->assertSame('verified-new@example.com', $user->refresh()->email);
        $this->assertSame(1, $user->auth_session_version);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(EmailChangeRequestStatus::Confirmed, $createdRequest->request->refresh()->status);
        $this->assertNotNull($createdRequest->request->confirmed_at);
        $this->assertNotNull(UserPasswordResetToken::query()->sole()->revoked_at);
        $this->assertNotNull(UserPasswordChangeToken::query()->sole()->revoked_at);
        Notification::assertSentTo($user, PublicEmailChangedNewNotification::class);
        Notification::assertSentOnDemand(PublicEmailChangedOldNotification::class);
    }

    public function test_email_confirmation_expires_another_stale_public_session(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'stale-email-session@example.com']);
        $createdRequest = $this->createRequest($user, 'current-email-session@example.com');

        app(ConfirmPublicUserEmailChange::class)->confirm(
            $createdRequest->request,
            $createdRequest->confirmationToken,
        );

        $this->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => 0,
            'password_hash_web' => (string) $user->password,
        ])->actingAs($user->refresh())
            ->get(route('account.dashboard'))
            ->assertRedirect(route('login.show'))
            ->assertSessionHas(
                'error',
                'Your account identity changed. Log in again with your current email address.',
            );

        $this->assertGuest();
    }

    public function test_completion_notification_failure_does_not_turn_committed_change_into_failure(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'notice-old@example.com']);
        $createdRequest = $this->createRequest($user, 'notice-new@example.com');
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated completion notice failure.'));

        $confirmedUser = app(ConfirmPublicUserEmailChange::class)->confirm(
            $createdRequest->request,
            $createdRequest->confirmationToken,
        );

        $this->assertSame('notice-new@example.com', $confirmedUser->email);
        $this->assertSame(EmailChangeRequestStatus::Confirmed, $createdRequest->request->refresh()->status);
    }

    public function test_expired_replayed_and_conflicting_confirmation_are_rejected(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'old@example.com']);
        $expired = $this->createRequest($user, 'expired@example.com');
        $expired->request->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->post(route('account.email.confirm', [$expired->request, $expired->confirmationToken]))
            ->assertOk()
            ->assertSee('link has expired');
        $this->assertSame('old@example.com', $user->refresh()->email);

        $expired->request->forceFill([
            'status' => EmailChangeRequestStatus::Cancelled,
            'cancelled_at' => now(),
        ])->save();
        $confirmed = $this->createRequest($user, 'confirmed@example.com');
        app(ConfirmPublicUserEmailChange::class)->confirm($confirmed->request, $confirmed->confirmationToken);

        $this->post(route('account.email.confirm', [$confirmed->request, $confirmed->confirmationToken]))
            ->assertOk()
            ->assertSee('invalid or has already been used');

        config()->set('accounts.email_change.cooldown_days', 0);
        $conflict = $this->createRequest($user->refresh(), 'later-occupied@example.com');
        $this->activeUser(['email' => 'later-occupied@example.com']);

        $this->post(route('account.email.confirm', [$conflict->request, $conflict->confirmationToken]))
            ->assertOk()
            ->assertSee('no longer available');
        $this->assertSame('confirmed@example.com', $user->refresh()->email);
    }

    public function test_cooldown_blocks_after_confirmation_and_zero_disables_it(): void
    {
        Notification::fake();
        $user = $this->activeUser();
        $first = $this->createRequest($user, 'first-confirmed@example.com');
        app(ConfirmPublicUserEmailChange::class)->confirm($first->request, $first->confirmationToken);

        try {
            $this->createRequest($user->refresh(), 'blocked@example.com');
            $this->fail('The configured cooldown should block another request.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('after', $exception->errors()['newEmail'][0]);
        }

        config()->set('accounts.email_change.cooldown_days', 0);
        $second = $this->createRequest($user->refresh(), 'allowed@example.com');

        $this->assertSame(EmailChangeRequestStatus::Pending, $second->request->status);
    }

    public function test_old_mailbox_can_cancel_pending_request_or_report_confirmed_change(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'old-security@example.com']);
        $pending = $this->createRequest($user, 'pending@example.com');

        $this->get(route('account.email.security.show', [$pending->request, $pending->securityToken]))
            ->assertOk()
            ->assertSee('Cancel a pending request');
        $this->assertSame(EmailChangeRequestStatus::Pending, $pending->request->refresh()->status);

        $this->post(route('account.email.security.store', [$pending->request, $pending->securityToken]))
            ->assertOk()
            ->assertSee('pending email change was cancelled');
        $this->assertSame(EmailChangeRequestStatus::Cancelled, $pending->request->refresh()->status);

        $confirmed = $this->createRequest($user, 'reported@example.com');
        app(ConfirmPublicUserEmailChange::class)->confirm($confirmed->request, $confirmed->confirmationToken);

        $response = $this->post(route('account.email.security.store', [
            $confirmed->request,
            $confirmed->securityToken,
        ]));
        $ticket = SupportTicket::query()->where('category', SupportTicketCategoryKey::EmailChangeSecurity)->sole();

        $response->assertRedirectContains('/support/thread/'.$ticket->getKey().'/');
        $this->assertSame(SupportTicketPublicAccessMode::ExternalSecurityReporter, $ticket->public_access_mode);
        $this->assertSame($ticket->getKey(), $confirmed->request->refresh()->support_ticket_id);
    }

    public function test_recovery_key_email_change_cancels_pending_authenticated_request(): void
    {
        Notification::fake();
        $recoveryKey = 'RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF';
        $lookup = app(RecoveryKeyLookupDigester::class)->current($recoveryKey);
        $user = $this->activeUser([
            'email' => 'recovery-old@example.com',
            'recovery_key_hash' => Hash::make($recoveryKey),
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_last_used_at' => null,
        ]);
        $pending = $this->createRequest($user, 'pending-standard@example.com');

        $recoveryRequest = app(RequestEmailChangeWithRecoveryKey::class)->request(
            $recoveryKey,
            'recovery-new@example.com',
            '127.0.0.1',
            'Feature Test Browser',
        );

        $this->assertSame(EmailChangeRequestStatus::Cancelled, $pending->request->refresh()->status);
        $this->assertNotNull($pending->request->cancelled_at);
        $this->assertSame('recovery-old@example.com', $user->refresh()->email);
        $this->assertSame(EmailChangeMethod::RecoveryKey, $recoveryRequest->request->method);

        app(ConfirmPublicUserEmailChange::class)->confirm(
            $recoveryRequest->request,
            $recoveryRequest->confirmationToken,
        );

        $this->assertSame('recovery-new@example.com', $user->refresh()->email);
    }

    public function test_logs_exclude_email_addresses_passwords_and_tokens(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'private-old@example.com']);
        $createdRequest = $this->createRequest($user, 'private-new@example.com');
        app(ConfirmPublicUserEmailChange::class)->confirm(
            $createdRequest->request,
            $createdRequest->confirmationToken,
        );

        $logContents = (string) file_get_contents($this->accountLogPath);

        $this->assertStringContainsString('public_user.email_change_requested', $logContents);
        $this->assertStringContainsString('public_user.email_change_confirmed', $logContents);
        $this->assertStringNotContainsString('private-old@example.com', $logContents);
        $this->assertStringNotContainsString('private-new@example.com', $logContents);
        $this->assertStringNotContainsString('CurrentPassword123!', $logContents);
        $this->assertStringNotContainsString($createdRequest->confirmationToken, $logContents);
        $this->assertStringNotContainsString($createdRequest->securityToken, $logContents);
    }

    /**
     * Create a request through the production action and expose its one-time tokens only to the test.
     */
    private function createRequest(User $user, string $newEmail)
    {
        return app(RequestPublicUserEmailChange::class)->request(
            $user,
            'CurrentPassword123!',
            $newEmail,
            '127.0.0.1',
            'Feature Test Browser',
        );
    }

    /**
     * Create an active verified user with a stable current password.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create([
            'status' => PublicUserStatus::Active,
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            ...$overrides,
        ]);
    }
}
