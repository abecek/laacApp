<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\PublicAuthConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Consent\AgreementKey;
use App\Livewire\Public\Auth\LoginForm;
use App\Models\Auth\UserLoginEvent;
use App\Models\Consent\Agreement;
use App\Models\User;
use Database\Seeders\AgreementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PublicLoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_public_theme_login_form(): void
    {
        $this->withoutVite();

        $response = $this->get(route('login.show'));

        $response->assertOk();
        $response->assertSee('Login');
        $response->assertSee('Password');
    }

    public function test_authenticated_user_is_redirected_away_from_login_page(): void
    {
        $this->actingAs($this->activeUser(['email' => 'already-logged-in@example.com']));

        $this->get(route('login.show'))
            ->assertRedirect(route('home'));
    }

    public function test_guest_redirect_to_login_carries_safe_get_target(): void
    {
        $this->get(route('account.security'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.security')]));
    }

    public function test_active_verified_user_can_login_with_email(): void
    {
        $user = $this->activeUser([
            'email' => 'login@example.com',
            'nickname' => 'LoginKnight',
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, session(AuthSessionVersion::PUBLIC_SESSION_KEY));
        $this->assertDatabaseHas('users_login_events', [
            'user_id' => $user->getKey(),
        ]);
    }

    public function test_login_page_renders_turnstile_when_login_is_protected(): void
    {
        $this->withoutVite();
        $this->configureLoginTurnstile();

        $this->get(route('login.show'))
            ->assertOk()
            ->assertSee('humanChallengeWidget')
            ->assertSee('public-login-site-key')
            ->assertSee('login');
    }

    public function test_protected_login_requires_and_verifies_turnstile_before_authentication(): void
    {
        $user = $this->activeUser([
            'email' => 'turnstile-login@example.com',
        ]);
        $this->configureLoginTurnstile();

        Livewire::test(LoginForm::class)
            ->set('identifier', 'turnstile-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertHasErrors(['humanChallengeToken']);

        $this->assertGuest();
        $this->assertDatabaseMissing('users_login_events', [
            'user_id' => $user->getKey(),
        ]);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'login',
                'hostname' => 'laac.test',
            ]),
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'turnstile-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('humanChallengeToken', 'login-token')
            ->call('login')
            ->assertRedirect(route('account.dashboard'))
            ->assertSet('humanChallengeToken', '');

        $this->assertAuthenticatedAs($user);
        Http::assertSentCount(1);
    }

    public function test_public_session_configuration_is_normalized(): void
    {
        config()->set('accounts.session.lifetime_minutes', 1440);
        config()->set('accounts.session.expire_on_close', true);

        $authConfig = app(PublicAuthConfiguration::class);

        $this->assertSame(1440, $authConfig->publicSessionLifetimeMinutes());
        $this->assertTrue($authConfig->publicSessionExpireOnClose());

        config()->set('accounts.session.lifetime_minutes', 1);
        $this->assertSame(5, $authConfig->publicSessionLifetimeMinutes());

        config()->set('accounts.session.lifetime_minutes', 20_000);
        $this->assertSame(10_080, $authConfig->publicSessionLifetimeMinutes());
    }

    public function test_login_can_redirect_to_safe_explicit_target_and_clear_stale_intended_url(): void
    {
        $user = $this->activeUser([
            'email' => 'explicit-redirect-login@example.com',
        ]);
        session()->put('url.intended', route('account.profile.edit'));

        Livewire::withQueryParams(['redirect' => route('account.security')])
            ->test(LoginForm::class)
            ->set('identifier', 'explicit-redirect-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.security'))
            ->assertSet('redirectUrl', null);

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has('url.intended'));
    }

    public function test_login_clears_stale_intended_url_without_using_it_as_target(): void
    {
        $user = $this->activeUser([
            'email' => 'intended-login@example.com',
        ]);
        session()->put('url.intended', route('account.security'));

        Livewire::test(LoginForm::class)
            ->set('identifier', 'intended-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'))
            ->assertSet('redirectUrl', null);

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has('url.intended'));
    }

    public function test_login_rejects_external_redirect_targets(): void
    {
        $user = $this->activeUser([
            'email' => 'external-redirect-login@example.com',
        ]);

        Livewire::withQueryParams(['redirect' => 'https://evil.example/account/security'])
            ->test(LoginForm::class)
            ->set('identifier', 'external-redirect-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_with_outdated_required_agreements_cannot_create_login_session(): void
    {
        $this->freezeTime();
        $this->seed(AgreementSeeder::class);
        $oldServerRulesVersion = Agreement::query()
            ->where('key', AgreementKey::SERVER_RULES)
            ->firstOrFail()
            ->versions()
            ->firstOrFail();
        $user = $this->activeUser([
            'email' => 'outdated-agreement-login@example.com',
        ]);

        $user->agreementAcceptances()->create([
            'agreement_id' => $oldServerRulesVersion->agreement_id,
            'agreement_version_id' => $oldServerRulesVersion->id,
            'accepted_at' => now(),
        ]);

        $newServerRulesVersion = $oldServerRulesVersion->agreement->versions()->create([
            'version' => '2.0',
            'status' => 'active',
            'published_at' => now(),
        ]);
        $newServerRulesVersion->translations()->create([
            'locale' => 'en',
            'title' => 'Server Rules',
            'body' => '<p>Updated required rules.</p>',
            'body_format' => 'html',
        ]);

        $loginComponent = Livewire::test(LoginForm::class)
            ->set('identifier', 'outdated-agreement-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertSee('Your account must accept updated required agreements before login.')
            ->assertSee('Updated Required Agreements')
            ->assertSee('Version 2.0')
            ->assertSee('Updated required rules.');

        app()->setLocale('pl');
        Livewire::test(LoginForm::class)
            ->set('identifier', 'outdated-agreement-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertSee('Zaktualizowane wymagane zgody')
            ->assertSee('Wersja 2.0')
            ->assertSee('Zaakceptuj zgody');
        app()->setLocale('en');

        $this->assertGuest();
        $this->assertDatabaseMissing('users_login_events', [
            'user_id' => $user->getKey(),
        ]);

        $loginComponent
            ->set('acceptedAgreementIds', [$newServerRulesVersion->id])
            ->call('acceptAgreements')
            ->assertSee('Required agreements accepted. Please log in again.');

        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->getKey(),
            'agreement_version_id' => $newServerRulesVersion->id,
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'outdated-agreement-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_identifier_can_be_configured_to_nickname(): void
    {
        config()->set('accounts.login.identifier', 'nickname');

        $user = $this->activeUser([
            'email' => 'nickname-login@example.com',
            'nickname' => 'NicknameKnight',
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'NicknameKnight')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_identifier_can_accept_email_or_nickname(): void
    {
        config()->set('accounts.login.identifier', 'email_or_nickname');

        $user = $this->activeUser([
            'email' => 'both-login@example.com',
            'nickname' => 'BothKnight',
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'BothKnight')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_pending_user_sees_activation_message_and_resend_link(): void
    {
        User::factory()->unverified()->create([
            'email' => 'pending-login@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'pending-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertSee('Your account is waiting for email activation.')
            ->assertSee(route('verification.resend.show'), false);

        $this->assertGuest();
    }

    public function test_suspended_user_cannot_login_and_sees_suspension_message(): void
    {
        $user = $this->activeUser([
            'email' => 'suspended-login@example.com',
            'status' => PublicUserStatus::Suspended,
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', (string) $user->email)
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertSee('Your account is suspended. Please contact support if you believe this is a mistake.');

        $this->assertGuest();
    }

    public function test_authenticated_suspended_user_is_logged_out_on_next_request(): void
    {
        $user = $this->activeUser([
            'email' => 'suspended-session@example.com',
        ]);

        $this->actingAs($user);

        $user->forceFill([
            'status' => PublicUserStatus::Suspended,
        ])->save();

        $this->get(route('account.dashboard'))
            ->assertRedirect(route('login.show'))
            ->assertSessionHas('error',
                'Your account is suspended. Please contact support if you believe this is a mistake.');

        $this->assertGuest();
    }

    public function test_inactive_users_and_wrong_passwords_cannot_login(): void
    {
        foreach ([PublicUserStatus::Banned, PublicUserStatus::Deleted] as $status) {
            $user = $this->activeUser([
                'email' => $status->value.'@example.com',
                'status' => $status,
            ]);

            Livewire::test(LoginForm::class)
                ->set('identifier', (string) $user->email)
                ->set('password', 'CorrectHorseBatteryStaple123!')
                ->call('login')
                ->assertSee('These credentials do not match an active account.');

            $this->assertGuest();
        }

        $this->activeUser(['email' => 'wrong-password@example.com']);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'wrong-password@example.com')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertSee('These credentials do not match an active account.');

        $this->assertGuest();
    }

    public function test_failed_login_limiter_blocks_and_successful_login_clears_attempts(): void
    {
        Cache::flush();
        config()->set('accounts.login.failed_attempts_limit', 2);
        config()->set('accounts.login.failed_attempts_decay_seconds', 900);

        $this->activeUser(['email' => 'limited-login@example.com']);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'limited-login@example.com')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertSee('These credentials do not match an active account.');

        Livewire::test(LoginForm::class)
            ->set('identifier', 'limited-login@example.com')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertSee('These credentials do not match an active account.');

        Livewire::test(LoginForm::class)
            ->set('identifier', 'limited-login@example.com')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertSee('Too many attempts. Please try again later.');

        Cache::flush();

        Livewire::test(LoginForm::class)
            ->set('identifier', 'limited-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticated();
    }

    public function test_login_events_can_be_disabled(): void
    {
        config()->set('accounts.public_login_history.enabled', false);

        $this->activeUser(['email' => 'no-event-login@example.com']);

        Livewire::test(LoginForm::class)
            ->set('identifier', 'no-event-login@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.dashboard'));

        $this->assertSame(0, UserLoginEvent::query()->count());
    }

    public function test_sidebar_changes_between_guest_and_authenticated_user(): void
    {
        $this->withoutVite();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Register account')
            ->assertSee('Login')
            ->assertSee('Guest</span>', false)
            ->assertSee('Account is not logged in')
            ->assertDontSee('My Account')
            ->assertDontSee('Logout')
            ->assertDontSee('Logged In</span>', false);

        $this->actingAs($this->activeUser(['email' => 'sidebar@example.com']));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('My Account')
            ->assertSee('Logged In</span>', false)
            ->assertSee('Account is logged in')
            ->assertSee('Logout')
            ->assertDontSee('Register account')
            ->assertDontSee('Guest</span>', false);
    }

    public function test_logout_invalidates_public_session(): void
    {
        $this->actingAs($this->activeUser(['email' => 'logout@example.com']));

        $this->post(route('logout'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_get_logout_returns_safe_method_error_without_ending_session(): void
    {
        $this->withoutVite();
        $user = $this->activeUser(['email' => 'logout-get@example.com']);
        $this->actingAs($user);

        $this->get(route('logout.method-not-allowed'))
            ->assertStatus(405)
            ->assertHeader('Allow', 'POST')
            ->assertSee('Logout requires confirmation')
            ->assertSee('Opening the logout address does not end your session.')
            ->assertDontSee('MethodNotAllowedHttpException');

        $this->assertAuthenticatedAs($user);
    }

    public function test_guest_cannot_submit_logout(): void
    {
        $this->post(route('logout'))
            ->assertRedirect(route('login.show'));
    }

    /**
     * Create a public user that can authenticate with the known test password.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
            'status' => PublicUserStatus::Active,
            ...$overrides,
        ]);
    }

    private function configureLoginTurnstile(): void
    {
        config()->set([
            'human-challenge.provider' => 'turnstile',
            'human-challenge.protected_purposes' => ['login'],
            'human-challenge.turnstile.site_key' => 'public-login-site-key',
            'human-challenge.turnstile.secret_key' => 'private-login-secret-key',
            'human-challenge.turnstile.allowed_hostnames' => ['laac.test'],
        ]);
    }
}
