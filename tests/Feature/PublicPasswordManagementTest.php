<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\ConfirmPublicUserPasswordChange;
use App\Application\Auth\CreatePasswordChangeToken;
use App\Application\Auth\CreatePasswordResetToken;
use App\Application\Auth\Notifications\PublicPasswordChangeConfirmNotification;
use App\Application\Auth\Notifications\PublicPasswordChangedNotification;
use App\Application\Auth\Notifications\PublicPasswordResetCompletedNotification;
use App\Application\Auth\Notifications\PublicUserPasswordResetNotification;
use App\Application\Auth\RequestPublicUserPasswordReset;
use App\Domain\Auth\PublicUserStatus;
use App\Livewire\Public\Auth\PasswordChangeForm;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PublicPasswordManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_dashboard_requires_login_and_renders_public_user_summary(): void
    {
        $this->withoutVite();

        $this->get(route('account.dashboard'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.dashboard')]));

        $this->actingAs($this->activeUser([
            'email' => 'dashboard@example.com',
            'nickname' => 'DashboardKnight',
            'country_code' => 'PL',
        ]));

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('DashboardKnight')
            ->assertSee('dashboard@example.com')
            ->assertSee(route('account.profile.edit'), false);
    }

    public function test_account_dashboard_renders_recovery_key_status(): void
    {
        $this->withoutVite();

        $this->actingAs($this->activeUser([
            'email' => 'recovery-missing@example.com',
            'recovery_key_hash' => null,
            'recovery_key_revoked_at' => null,
        ]));

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('Recovery key')
            ->assertSee('Not generated');

        $this->flushSession();
        $this->actingAs($this->activeUser([
            'email' => 'recovery-generated@example.com',
            'recovery_key_hash' => 'hashed-recovery-key',
            'recovery_key_revoked_at' => null,
        ]));

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('Recovery key')
            ->assertSee('Generated');
    }

    public function test_password_change_page_has_back_link_to_account_dashboard(): void
    {
        $this->withoutVite();
        $this->actingAs($this->activeUser());

        $this->get(route('account.password.edit'))
            ->assertOk()
            ->assertSee('Back')
            ->assertSee(route('account.security'), false);
    }

    public function test_polish_password_change_localizes_form_and_validation(): void
    {
        $this->withoutVite();
        $this->actingAs($this->activeUser())->get('/pl/account/password')
            ->assertOk()
            ->assertSee('Zmień hasło')
            ->assertSee('Powtórz nowe hasło')
            ->assertSee('Wyślij e-mail z potwierdzeniem')
            ->assertDontSee('Send Confirmation Email');

        app()->setLocale('pl');
        Livewire::test(PasswordChangeForm::class)
            ->set('password', 'short')
            ->call('requestPasswordChange')
            ->assertSee('Wypełnij pole „aktualne hasło”.')
            ->assertSee('Pole „hasło” musi zawierać co najmniej 8 znaków.');
    }

    public function test_forgot_password_page_has_back_link_to_login(): void
    {
        $this->withoutVite();

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Back')
            ->assertSee(route('login.show'), false);
    }

    public function test_password_change_request_sends_confirmation_and_does_not_change_password_immediately(): void
    {
        Notification::fake();

        $user = $this->activeUser(['email' => 'change@example.com']);
        $this->actingAs($user);

        Livewire::test(PasswordChangeForm::class)
            ->set('currentPassword', 'CurrentPassword123!')
            ->set('password', 'NewPassword123!')
            ->set('passwordConfirmation', 'NewPassword123!')
            ->call('requestPasswordChange')
            ->assertSee('Confirmation email sent.')
            ->assertSee('Your password will change only after you confirm that link.');

        $user->refresh();

        $this->assertTrue(Hash::check('CurrentPassword123!', $user->password));
        $this->assertDatabaseHas('user_password_change_tokens', [
            'user_id' => $user->getKey(),
        ]);
        $this->assertSame(1, UserPasswordChangeToken::query()->where('user_id', $user->getKey())->count());

        Notification::assertSentTo($user, PublicPasswordChangeConfirmNotification::class);
    }

    public function test_password_change_rejects_invalid_current_password(): void
    {
        Notification::fake();

        $user = $this->activeUser(['email' => 'wrong-current@example.com']);
        $this->actingAs($user);

        Livewire::test(PasswordChangeForm::class)
            ->set('currentPassword', 'WrongPassword123!')
            ->set('password', 'NewPassword123!')
            ->set('passwordConfirmation', 'NewPassword123!')
            ->call('requestPasswordChange')
            ->assertSee('The current password is invalid.');

        $this->assertSame(0, UserPasswordChangeToken::query()->where('user_id', $user->getKey())->count());
        Notification::assertNothingSent();
    }

    public function test_password_change_get_does_not_change_password_and_post_confirms_it(): void
    {
        Notification::fake();

        $user = $this->activeUser(['email' => 'confirm-change@example.com']);
        $createdToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->get(route('account.password.confirm.show', [$user, $createdToken->rawToken]))
            ->assertOk()
            ->assertSee('Confirm Password Change');

        $this->assertTrue(Hash::check('CurrentPassword123!', $user->refresh()->password));
        Notification::assertNotSentTo($user, PublicPasswordChangedNotification::class);

        $this->post(route('account.password.confirm', [$user, $createdToken->rawToken]), [
            'password' => 'ChangedPassword123!',
        ])
            ->assertOk()
            ->assertSee('Your password has been changed.');

        $this->assertTrue(Hash::check('ChangedPassword123!', $user->refresh()->password));
        $this->assertNotNull($createdToken->token->refresh()->used_at);
        Notification::assertSentTo($user, PublicPasswordChangedNotification::class);
    }

    public function test_password_change_get_does_not_consume_confirmation_submit_limit(): void
    {
        Notification::fake();
        Cache::flush();
        config()->set('accounts.password_change.confirm_rate_limit_per_period', 1);

        $user = $this->activeUser(['email' => 'change-get-limit@example.com']);
        $createdToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->get(route('account.password.confirm.show', [$user, $createdToken->rawToken]))
            ->assertOk();
        $this->get(route('account.password.confirm.show', [$user, $createdToken->rawToken]))
            ->assertOk();

        $this->post(route('account.password.confirm', [$user, $createdToken->rawToken]), [
            'password' => 'ChangedPassword123!',
            'password_confirmation' => 'ChangedPassword123!',
        ])
            ->assertOk()
            ->assertSee('Your password has been changed.');
    }

    public function test_password_change_confirmation_requires_the_same_new_password_again(): void
    {
        $user = $this->activeUser(['email' => 'change-password-match@example.com']);
        $createdToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );
        $showUrl = route('account.password.confirm.show', [$user, $createdToken->rawToken]);

        $this->from($showUrl)
            ->post(route('account.password.confirm', [$user, $createdToken->rawToken]), [
                'password' => 'DifferentPassword123!',
                'password_confirmation' => 'DifferentPassword123!',
            ])
            ->assertRedirect($showUrl)
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('CurrentPassword123!', $user->refresh()->password));
        $this->assertNull($createdToken->token->refresh()->used_at);
    }

    public function test_password_change_confirmation_submit_is_rate_limited(): void
    {
        Notification::fake();
        Cache::flush();
        config()->set('accounts.password_change.confirm_rate_limit_per_period', 1);

        $user = $this->activeUser(['email' => 'change-submit-limit@example.com']);
        $createdToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->post(route('account.password.confirm', [$user, $createdToken->rawToken]), [
            'password' => 'ChangedPassword123!',
            'password_confirmation' => 'ChangedPassword123!',
        ])
            ->assertOk()
            ->assertSee('Your password has been changed.');

        $this->post(route('account.password.confirm', [$user, $createdToken->rawToken]), [
            'password' => 'ChangedPassword123!',
            'password_confirmation' => 'ChangedPassword123!',
        ])
            ->assertOk()
            ->assertSee('Too many attempts. Please try again later.');
    }

    public function test_current_session_survives_confirmed_password_change_after_hash_refresh(): void
    {
        $user = $this->activeUser(['email' => 'current-session-change@example.com']);
        $oldPasswordHash = (string) $user->password;
        $createdToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->withSession([
            'login_web_'.sha1(SessionGuard::class) => $user->getKey(),
            AuthSessionVersion::PUBLIC_SESSION_KEY => (int) $user->auth_session_version,
            'password_hash_web' => $oldPasswordHash,
        ])
            ->post(route('account.password.confirm', [$user, $createdToken->rawToken]), [
                'password' => 'ChangedPassword123!',
                'password_confirmation' => 'ChangedPassword123!',
            ])
            ->assertOk();

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('current-session-change@example.com');
    }

    public function test_other_sessions_are_logged_out_after_confirmed_password_change(): void
    {
        $user = $this->activeUser(['email' => 'other-session-change@example.com']);
        $oldPasswordHash = (string) $user->password;
        $staleSession = [
            'login_web_'.sha1(SessionGuard::class) => $user->getKey(),
            AuthSessionVersion::PUBLIC_SESSION_KEY => (int) $user->auth_session_version,
            'password_hash_web' => $oldPasswordHash,
        ];
        $createdToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->app->make(ConfirmPublicUserPasswordChange::class)
            ->confirm($user, $createdToken->rawToken, 'ChangedPassword123!', request());

        $this->withSession($staleSession)
            ->get(route('account.dashboard'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.dashboard')]));

        $this->assertSame(1, (int) $user->refresh()->auth_session_version);
    }

    public function test_stale_sessions_are_logged_out_after_password_change(): void
    {
        $user = $this->activeUser(['email' => 'stale-session-change@example.com']);
        $oldPasswordHash = (string) $user->password;

        $user->forceFill(['password' => Hash::make('ChangedPassword123!')])->save();

        $this->withSession(['password_hash_web' => $oldPasswordHash])
            ->actingAs($user)
            ->get(route('account.dashboard'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.dashboard')]));
    }

    public function test_forgot_password_response_is_neutral_and_only_active_verified_users_receive_mail(): void
    {
        Notification::fake();

        $activeUser = $this->activeUser(['email' => 'reset-active@example.com']);
        $pendingUser = User::factory()->unverified()->create(['email' => 'reset-pending@example.com']);
        $bannedUser = $this->activeUser([
            'email' => 'reset-banned@example.com',
            'status' => PublicUserStatus::Banned,
        ]);

        foreach (['missing@example.com', 'reset-pending@example.com', 'reset-banned@example.com'] as $email) {
            $this->post(route('password.email'), ['email' => $email])
                ->assertSessionHas('status', RequestPublicUserPasswordReset::NEUTRAL_MESSAGE);
        }

        $this->post(route('password.email'), ['email' => 'reset-active@example.com'])
            ->assertSessionHas('status', RequestPublicUserPasswordReset::NEUTRAL_MESSAGE);

        Notification::assertSentTo($activeUser, PublicUserPasswordResetNotification::class);
        Notification::assertNotSentTo($pendingUser, PublicUserPasswordResetNotification::class);
        Notification::assertNotSentTo($bannedUser, PublicUserPasswordResetNotification::class);
    }

    public function test_forgot_password_explains_active_unverified_email_state(): void
    {
        Notification::fake();

        $user = $this->activeUser([
            'email' => 'reset-active-unverified@example.com',
            'email_verified_at' => null,
        ]);

        $this->from(route('password.request'))
            ->followingRedirects()
            ->post(route('password.email'), ['email' => 'reset-active-unverified@example.com'])
            ->assertOk()
            ->assertSee('Your account is waiting for email activation.')
            ->assertSee('Request a new activation link.')
            ->assertSee(route('verification.resend.show'), false);

        Notification::assertNotSentTo($user, PublicUserPasswordResetNotification::class);
    }

    public function test_reset_get_does_not_change_password_and_post_resets_it(): void
    {
        Notification::fake();

        $user = $this->activeUser(['email' => 'reset-post@example.com']);
        $createdToken = $this->app->make(CreatePasswordResetToken::class)->create($user);

        $this->get(route('password.reset', [$user, $createdToken->rawToken]))
            ->assertOk()
            ->assertSee('Reset Password');

        $this->assertTrue(Hash::check('CurrentPassword123!', $user->refresh()->password));
        Notification::assertNotSentTo($user, PublicPasswordResetCompletedNotification::class);

        $this->post(route('password.update', [$user, $createdToken->rawToken]), [
            'password' => 'ResetPassword123!',
            'password_confirmation' => 'ResetPassword123!',
        ])
            ->assertOk()
            ->assertSee('Your password has been reset.');

        $this->assertTrue(Hash::check('ResetPassword123!', $user->refresh()->password));
        $this->assertNotNull($createdToken->token->refresh()->used_at);
        Notification::assertSentTo($user, PublicPasswordResetCompletedNotification::class);
    }

    public function test_reset_get_does_not_consume_reset_submit_limit(): void
    {
        Notification::fake();
        Cache::flush();
        config()->set('accounts.password_reset.submit_rate_limit_per_minute', 1);

        $user = $this->activeUser(['email' => 'reset-get-limit@example.com']);
        $createdToken = $this->app->make(CreatePasswordResetToken::class)->create($user);

        $this->get(route('password.reset', [$user, $createdToken->rawToken]))
            ->assertOk();
        $this->get(route('password.reset', [$user, $createdToken->rawToken]))
            ->assertOk();

        $this->post(route('password.update', [$user, $createdToken->rawToken]), [
            'password' => 'ResetPassword123!',
            'password_confirmation' => 'ResetPassword123!',
        ])
            ->assertOk()
            ->assertSee('Your password has been reset.');
    }

    public function test_reset_submit_is_rate_limited(): void
    {
        Notification::fake();
        Cache::flush();
        config()->set('accounts.password_reset.submit_rate_limit_per_minute', 1);

        $user = $this->activeUser(['email' => 'reset-submit-limit@example.com']);
        $createdToken = $this->app->make(CreatePasswordResetToken::class)->create($user);

        $this->post(route('password.update', [$user, $createdToken->rawToken]), [
            'password' => 'ResetPassword123!',
            'password_confirmation' => 'ResetPassword123!',
        ])
            ->assertOk()
            ->assertSee('Your password has been reset.');

        $this->post(route('password.update', [$user, $createdToken->rawToken]), [
            'password' => 'ResetPassword123!',
            'password_confirmation' => 'ResetPassword123!',
        ])
            ->assertOk()
            ->assertSee('Too many attempts. Please try again later.');
    }

    public function test_stale_sessions_are_logged_out_after_guest_password_reset(): void
    {
        $user = $this->activeUser(['email' => 'stale-session-reset@example.com']);
        $oldPasswordHash = (string) $user->password;
        $createdToken = $this->app->make(CreatePasswordResetToken::class)->create($user);

        $this->post(route('password.update', [$user, $createdToken->rawToken]), [
            'password' => 'ResetPassword123!',
            'password_confirmation' => 'ResetPassword123!',
        ])->assertOk();

        $user->refresh();

        $this->withSession(['password_hash_web' => $oldPasswordHash])
            ->actingAs($user)
            ->get(route('account.dashboard'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.dashboard')]));
    }

    public function test_successful_reset_revokes_pending_change_tokens(): void
    {
        $user = $this->activeUser(['email' => 'cross-reset@example.com']);
        $changeToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('UnusedPassword123!'),
        );
        $resetToken = $this->app->make(CreatePasswordResetToken::class)->create($user);

        $this->post(route('password.update', [$user, $resetToken->rawToken]), [
            'password' => 'ResetPassword123!',
            'password_confirmation' => 'ResetPassword123!',
        ])->assertOk();

        $this->assertNotNull($changeToken->token->refresh()->revoked_at);
    }

    public function test_successful_change_revokes_pending_reset_tokens(): void
    {
        $user = $this->activeUser(['email' => 'cross-change@example.com']);
        $resetToken = $this->app->make(CreatePasswordResetToken::class)->create($user);
        $changeToken = $this->app->make(CreatePasswordChangeToken::class)->create(
            $user,
            Hash::make('ChangedPassword123!'),
        );

        $this->post(route('account.password.confirm', [$user, $changeToken->rawToken]), [
            'password' => 'ChangedPassword123!',
            'password_confirmation' => 'ChangedPassword123!',
        ])
            ->assertOk();

        $this->assertNotNull($resetToken->token->refresh()->revoked_at);
    }

    public function test_password_management_rate_limits_are_enforced(): void
    {
        Cache::flush();
        config()->set('accounts.password_reset.request_rate_limit_per_minute', 1);

        $this->post(route('password.email'), ['email' => 'limited@example.com'])
            ->assertSessionHas('status', RequestPublicUserPasswordReset::NEUTRAL_MESSAGE);

        $this->post(route('password.email'), ['email' => 'limited@example.com'])
            ->assertSessionHasErrors(['email']);
    }

    /**
     * Create a verified active user with a known password for auth/password tests.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            'status' => PublicUserStatus::Active,
            ...$overrides,
        ]);
    }
}
