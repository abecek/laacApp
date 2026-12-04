<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RecoveryKeyFormat;
use App\Application\Account\RecoveryKeyLookupDigester;
use App\Application\Auth\Notifications\PublicEmailChangeConfirmationNotification;
use App\Application\Auth\Notifications\PublicEmailChangedNewNotification;
use App\Application\Auth\Notifications\PublicEmailChangedOldNotification;
use App\Application\Auth\Notifications\PublicEmailChangeSecurityNotification;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Livewire\Public\Auth\RecoveryKeyEmailChangeForm;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class PublicRecoveryKeyEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private const string RECOVERY_KEY = 'RK1-ABCD-2345-EFGH-6789-JKLM-2NPQ';

    public function test_login_page_links_to_recovery_key_email_change_flow(): void
    {
        $this->withoutVite();

        $this->get(route('login.show'))
            ->assertOk()
            ->assertSee('Use recovery key to change it.')
            ->assertSee(route('recovery-key.email-change.show'), false);

        $this->get(route('recovery-key.email-change.show'))
            ->assertOk()
            ->assertSee('Recovery key')
            ->assertSee('novalidate', false)
            ->assertSee('required', false)
            ->assertSee('minlength="'.RecoveryKeyFormat::MAX_LENGTH.'"', false)
            ->assertSee('maxlength="'.RecoveryKeyFormat::MAX_LENGTH.'"', false)
            ->assertSee('pattern="'.RecoveryKeyFormat::HTML_PATTERN.'"', false)
            ->assertSee('placeholder="'.RecoveryKeyFormat::PLACEHOLDER.'"', false);
    }

    public function test_recovery_key_creates_pending_request_without_changing_current_identity(): void
    {
        Notification::fake();
        $user = $this->recoveryUser('current-recovery@example.com');

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', strtolower(self::RECOVERY_KEY))
            ->set('newEmail', 'new-recovery@example.com')
            ->set('newEmailConfirmation', 'new-recovery@example.com')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('current email remains active');

        $request = UserEmailChangeRequest::query()->sole();
        $this->assertSame('current-recovery@example.com', $user->refresh()->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->getAttribute('recovery_key_last_used_at'));
        $this->assertSame(EmailChangeMethod::RecoveryKey, $request->method);
        $this->assertSame(EmailChangeRequestStatus::Pending, $request->status);
        $this->assertSame('new-recovery@example.com', $request->new_email);
        Notification::assertSentOnDemand(PublicEmailChangeConfirmationNotification::class);
        Notification::assertSentOnDemand(PublicEmailChangeSecurityNotification::class);
    }

    public function test_delivery_failure_restores_request_superseded_by_recovery_attempt(): void
    {
        $user = $this->recoveryUser('restored-current@example.com');
        $existingRequest = $this->pendingEmailChange($user);
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated recovery notification failure.'));

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', 'undelivered-recovery@example.com')
            ->set('newEmailConfirmation', 'undelivered-recovery@example.com')
            ->call('submit')
            ->assertSee('could not change the email address right now');

        $failedRequest = UserEmailChangeRequest::query()->latest('id')->firstOrFail();
        $this->assertSame('restored-current@example.com', $user->refresh()->email);
        $this->assertSame(EmailChangeRequestStatus::Pending, $existingRequest->refresh()->status);
        $this->assertNull($existingRequest->cancelled_at);
        $this->assertSame(EmailChangeRequestStatus::Cancelled, $failedRequest->status);
    }

    public function test_new_mailbox_confirmation_changes_and_verifies_email_and_revokes_password_tokens(): void
    {
        Notification::fake();
        $user = $this->recoveryUser('old-recovery@example.com');
        $this->createPasswordTokens($user);

        $this->requestRecoveryEmailChange('confirmed-recovery@example.com');
        $request = UserEmailChangeRequest::query()->sole();
        $confirmationUrl = $this->confirmationUrl();

        $this->get($confirmationUrl)->assertOk()->assertSee('Confirm Email Change');
        $this->assertSame('old-recovery@example.com', $user->refresh()->email);

        $this->post($confirmationUrl)
            ->assertOk()
            ->assertSee('account email has been changed and verified');

        $this->assertSame('confirmed-recovery@example.com', $user->refresh()->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->getAttribute('recovery_key_last_used_at'));
        $this->assertSame(EmailChangeRequestStatus::Confirmed, $request->refresh()->status);
        $this->assertNotNull(UserPasswordResetToken::query()->sole()->revoked_at);
        $this->assertNotNull(UserPasswordChangeToken::query()->sole()->revoked_at);
        Notification::assertSentTo($user, PublicEmailChangedNewNotification::class);
        Notification::assertSentOnDemand(PublicEmailChangedOldNotification::class);
    }

    public function test_old_mailbox_can_cancel_pending_recovery_request_or_report_confirmed_change(): void
    {
        config()->set('game-bridge.security_report_hold_enabled', false);
        Notification::fake();
        $user = $this->recoveryUser('security-old@example.com');
        $this->requestRecoveryEmailChange('security-new@example.com');
        $request = UserEmailChangeRequest::query()->sole();
        $securityUrl = $this->securityUrl();

        $this->post($securityUrl)->assertOk()->assertSee('pending email change was cancelled');
        $this->assertSame(EmailChangeRequestStatus::Cancelled, $request->refresh()->status);

        Notification::fake();
        $this->requestRecoveryEmailChange('security-confirmed@example.com');
        $confirmedRequest = UserEmailChangeRequest::query()->latest('id')->firstOrFail();
        $this->post($this->confirmationUrl())->assertOk();
        $reportUrl = $this->securityUrl();

        $this->post($reportUrl)->assertRedirect();
        $ticket = SupportTicket::query()->sole();
        $this->assertSame(SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity, $ticket->category);
        $this->assertSame($ticket->getKey(), $confirmedRequest->refresh()->support_ticket_id);

        $this->post($reportUrl)->assertRedirect();
        $this->assertSame(1, SupportTicket::query()->count());
        $this->assertSame('security-confirmed@example.com', $user->refresh()->email);
    }

    public function test_old_mailbox_cancellation_blocks_another_recovery_request_when_security_holds_are_enabled(): void
    {
        config()->set('game-bridge.security_report_hold_enabled', true);
        Notification::fake();
        $user = $this->recoveryUser('security-old@example.com');
        $this->requestRecoveryEmailChange('security-new@example.com');

        $this->post($this->securityUrl())->assertOk()->assertSee('pending email change was cancelled');
        $this->assertSame(EmailChangeRequestStatus::Cancelled, UserEmailChangeRequest::query()->sole()->status);
        $this->assertSame('security_report', app(CharacterAccessHolds::class)->getWebRestriction($user));

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', 'security-retry@example.com')
            ->set('newEmailConfirmation', 'security-retry@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey']);

        $this->assertDatabaseCount('user_email_change_requests', 1);
    }

    public function test_recovery_key_email_change_rejects_invalid_pending_and_recently_used_keys(): void
    {
        Notification::fake();
        config()->set('accounts.recovery_key.usage_cooldown_days', 30);
        $user = $this->recoveryUser('unchanged@example.com');

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', 'RK1-ZZZZ-ZZZZ-ZZZZ-ZZZZ-ZZZZ-ZZZZ')
            ->set('newEmail', 'invalid@example.com')
            ->set('newEmailConfirmation', 'invalid@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey']);

        $pendingKey = 'RK1-WXYZ-2345-EFGH-6789-JKLM-2NPQ';
        $pendingLookup = app(RecoveryKeyLookupDigester::class)->current($pendingKey);
        UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'new_recovery_key_hash' => Hash::make($pendingKey),
            'new_recovery_key_lookup_key_id' => $pendingLookup->keyId,
            'new_recovery_key_lookup_digest' => $pendingLookup->digest,
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => now()->addDay(),
        ]);

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', $pendingKey)
            ->set('newEmail', 'pending@example.com')
            ->set('newEmailConfirmation', 'pending@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey'])
            ->assertSee('not active yet');

        $user->forceFill(['recovery_key_last_used_at' => now()])->save();
        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', 'cooldown@example.com')
            ->set('newEmailConfirmation', 'cooldown@example.com')
            ->call('submit')
            ->assertHasErrors(['recoveryKey'])
            ->assertSee('used recently');

        $this->assertSame('unchanged@example.com', $user->refresh()->email);
        $this->assertSame(0, UserEmailChangeRequest::query()->count());
        Notification::assertNothingSent();
    }

    public function test_recovery_key_email_change_rejects_ambiguous_characters_excluded_by_the_generator(): void
    {
        Notification::fake();
        app()->setLocale('pl');

        foreach ([
            'RK1-IIII-BBBB-CCCC-DDDD-EEEE-FFFF',
            'RK1-OOOO-BBBB-CCCC-DDDD-EEEE-FFFF',
        ] as $recoveryKey) {
            Livewire::test(RecoveryKeyEmailChangeForm::class)
                ->set('recoveryKey', $recoveryKey)
                ->set('newEmail', 'new@example.com')
                ->set('newEmailConfirmation', 'new@example.com')
                ->call('submit')
                ->assertHasErrors(['recoveryKey'])
                ->assertSee('Wprowadź prawidłowy klucz odzyskiwania.');
        }

        $this->assertSame(0, UserEmailChangeRequest::query()->count());
        Notification::assertNothingSent();
    }

    public function test_source_limiter_cannot_be_bypassed_by_rotating_recovery_keys(): void
    {
        config()->set('accounts.recovery_key.email_change_source_rate_limit_per_period', 2);
        config()->set('accounts.recovery_key.email_change_source_rate_limit_decay_seconds', 3600);

        foreach ([
            'RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF',
            'RK1-GGGG-HHHH-JJJJ-KKKK-LLLL-MMMM',
        ] as $key) {
            Livewire::test(RecoveryKeyEmailChangeForm::class)
                ->set('recoveryKey', $key)
                ->set('newEmail', strtolower(substr($key, 0, 4)).'@example.com')
                ->set('newEmailConfirmation', strtolower(substr($key, 0, 4)).'@example.com')
                ->call('submit');
        }

        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', 'RK1-NNNN-PPPP-QQQQ-RRRR-SSSS-TTTT')
            ->set('newEmail', 'third@example.com')
            ->set('newEmailConfirmation', 'third@example.com')
            ->call('submit')
            ->assertSee('Too many attempts');
    }

    private function requestRecoveryEmailChange(string $newEmail): void
    {
        Livewire::test(RecoveryKeyEmailChangeForm::class)
            ->set('recoveryKey', self::RECOVERY_KEY)
            ->set('newEmail', $newEmail)
            ->set('newEmailConfirmation', $newEmail)
            ->call('submit')
            ->assertHasNoErrors();
    }

    private function confirmationUrl(): string
    {
        $url = null;
        Notification::assertSentOnDemand(
            PublicEmailChangeConfirmationNotification::class,
            function (PublicEmailChangeConfirmationNotification $notification) use (&$url): bool {
                $url = $notification->toMail((object) [])->actionUrl;

                return is_string($url);
            },
        );
        $this->assertIsString($url);

        return $url;
    }

    private function securityUrl(): string
    {
        $url = null;
        Notification::assertSentOnDemand(
            PublicEmailChangeSecurityNotification::class,
            function (PublicEmailChangeSecurityNotification $notification) use (&$url): bool {
                $url = $notification->toMail((object) [])->actionUrl;

                return is_string($url);
            },
        );
        $this->assertIsString($url);

        return $url;
    }

    private function recoveryUser(string $email): User
    {
        $lookup = app(RecoveryKeyLookupDigester::class)->current(self::RECOVERY_KEY);

        return User::factory()->create([
            'status' => PublicUserStatus::Active,
            'email' => $email,
            'email_verified_at' => now(),
            'recovery_key_hash' => Hash::make(self::RECOVERY_KEY),
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_generated_at' => now()->subDay(),
            'recovery_key_last_used_at' => null,
        ]);
    }

    private function createPasswordTokens(User $user): void
    {
        UserPasswordResetToken::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', 'reset-token'),
            'expires_at' => now()->addHour(),
        ]);
        UserPasswordChangeToken::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', 'change-token'),
            'new_password_hash' => Hash::make('ReplacementPassword123!'),
            'expires_at' => now()->addHour(),
        ]);
    }

    private function pendingEmailChange(User $user): UserEmailChangeRequest
    {
        return UserEmailChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'method' => EmailChangeMethod::AccountAction,
            'old_email' => (string) $user->email,
            'new_email' => 'existing-pending@example.com',
            'confirmation_token_hash' => hash('sha256', 'existing-confirmation-token'),
            'security_token_hash' => hash('sha256', 'existing-security-token'),
            'security_token_ciphertext' => 'existing-encrypted-security-token',
            'status' => EmailChangeRequestStatus::Pending,
            'requested_at' => now(),
            'expires_at' => now()->addHour(),
        ]);
    }
}
