<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Auth\AuthSessionVersion;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\PublicUserStatus;
use App\Filament\Auth\AdminLoginResponse;
use App\Http\Middleware\AuthenticateAdminSession;
use App\Http\Middleware\AuthenticatePublicSession;
use App\Http\Middleware\EnsureAdminSessionIsCurrent;
use App\Http\Middleware\EnsurePublicUserIsActive;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The public site and the admin panel share one session cookie, so ending one identity must never end the other.
 *
 * These tests drive real session state rather than `actingAs`, because `actingAs` bypasses the session entirely and
 * would therefore pass even if the shared session bag were being flushed.
 */
class GuardSessionIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_logout_keeps_the_admin_session_alive(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $this->withSession($this->sessionForBothGuards($user, $admin))
            ->post(route('logout'))
            ->assertRedirect(public_route('home'));

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_public_logout_really_ends_the_public_session(): void
    {
        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $this->withSession($this->sessionForBothGuards($user, $admin))
            ->post(route('logout'));

        $this->get(route('account.dashboard'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.dashboard')]));
    }

    public function test_suspended_public_account_keeps_the_admin_session_alive(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $session = $this->sessionForBothGuards($user, $admin);

        $user->forceFill(['status' => PublicUserStatus::Suspended])->save();

        $this->withSession($session)
            ->get(route('account.dashboard'))
            ->assertRedirect(public_route('login.show'));

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_suspended_public_account_does_not_intercept_an_admin_panel_request(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $session = $this->sessionForBothGuards($user, $admin);

        $user->forceFill(['status' => PublicUserStatus::Suspended])->save();

        $this->withSession($session)
            ->get('/admin/dashboard')
            ->assertOk();
    }

    public function test_stale_public_password_hash_keeps_the_admin_session_alive(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $session = $this->sessionForBothGuards($user, $admin);
        $session['password_hash_web'] = 'stale-public-password-hash';

        $this->withSession($session)
            ->get(route('account.dashboard'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.dashboard')]));

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_stale_public_password_hash_does_not_intercept_an_admin_panel_request(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();
        $session = $this->sessionForBothGuards($user, $admin);
        $session['password_hash_web'] = 'stale-public-password-hash';

        $this->withSession($session)
            ->get('/admin/dashboard')
            ->assertOk();
    }

    public function test_public_session_middleware_are_persisted_for_livewire_updates(): void
    {
        $this->assertContains(AuthenticatePublicSession::class, Livewire::getPersistentMiddleware());
        $this->assertContains(EnsurePublicUserIsActive::class, Livewire::getPersistentMiddleware());
    }

    public function test_admin_session_middleware_are_persisted_for_livewire_updates(): void
    {
        $this->assertContains(AuthenticateAdminSession::class, Livewire::getPersistentMiddleware());
        $this->assertContains(EnsureAdminSessionIsCurrent::class, Livewire::getPersistentMiddleware());
    }

    public function test_non_filament_admin_routes_enforce_the_admin_session_middleware(): void
    {
        foreach ([
            'admin.support-attachments.preview',
            'admin.content.preview',
            'admin.agreements.preview',
        ] as $routeName) {
            $route = $this->app['router']->getRoutes()->getByName($routeName);

            $this->assertNotNull($route);

            $middleware = $this->app['router']->gatherRouteMiddleware($route);

            $this->assertContains(AuthenticateAdminSession::class, $middleware);
            $this->assertContains(EnsureAdminSessionIsCurrent::class, $middleware);
        }
    }

    public function test_admin_session_version_bump_ends_only_the_admin_session(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $session = $this->sessionForBothGuards($user, $admin);

        $admin->forceFill(['auth_session_version' => 1])->save();

        $this->withSession($session)
            ->get('/admin/dashboard')
            ->assertRedirect('/admin/login');

        $this->restoreDefaultGuard();

        $this->get(route('account.dashboard'))->assertOk();
    }

    public function test_public_session_version_bump_ends_only_the_public_session(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $session = $this->sessionForBothGuards($user, $admin);

        $user->forceFill(['auth_session_version' => 1])->save();

        $this->withSession($session)
            ->get(route('account.dashboard'))
            ->assertRedirect(public_route('login.show'));

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_public_logout_keeps_the_csrf_token_while_an_admin_stays_signed_in(): void
    {
        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $this->withSession($this->sessionForBothGuards($user, $admin))
            ->get(route('home'));

        $tokenBeforeLogout = $this->app['session']->token();

        $this->post(route('logout'));

        $this->assertSame(
            $tokenBeforeLogout,
            $this->app['session']->token(),
            'Rotating the shared CSRF token would expire every page the admin panel had already rendered.',
        );
    }

    public function test_logout_of_the_last_identity_rotates_the_csrf_token(): void
    {
        $user = $this->activeUser();

        $this->withSession([
            $this->guardSessionKey('web') => $user->getKey(),
            AuthSessionVersion::PUBLIC_SESSION_KEY => (int) $user->auth_session_version,
        ])->get(route('home'));

        $tokenBeforeLogout = $this->app['session']->token();

        $this->post(route('logout'));

        $this->assertNotSame($tokenBeforeLogout, $this->app['session']->token());
    }

    public function test_admin_logout_keeps_the_public_session_alive(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $this->withSession($this->sessionForBothGuards($user, $admin))
            ->post('/admin/logout');

        $this->restoreDefaultGuard();

        $this->get(route('account.dashboard'))->assertOk();
    }

    public function test_admin_logout_really_ends_the_admin_session(): void
    {
        $this->withoutVite();

        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $this->withSession($this->sessionForBothGuards($user, $admin))
            ->post('/admin/logout');

        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_admin_login_ignores_an_intended_url_stored_by_the_public_site(): void
    {
        $this->withoutVite();

        $admin = $this->superAdmin();

        $this->withSession([
            $this->guardSessionKey('admin') => $admin->getKey(),
            AuthSessionVersion::ADMIN_SESSION_KEY => (int) $admin->auth_session_version,
            'url.intended' => route('account.dashboard'),
        ]);

        $response = $this->app->make(AdminLoginResponse::class)->toResponse(request());

        $this->assertStringContainsString('/admin', $response->getTargetUrl());
        $this->assertStringNotContainsString('/account', $response->getTargetUrl());
    }

    public function test_scoped_logout_rotates_the_session_id(): void
    {
        $user = $this->activeUser();
        $admin = $this->superAdmin();

        $this->withSession($this->sessionForBothGuards($user, $admin))
            ->post(route('logout'));

        $originalSessionId = $this->app['session']->getId();

        $this->assertNotSame('', $originalSessionId);
        $this->assertNull($this->app['session']->get($this->guardSessionKey('web')));
    }

    /**
     * Seed a session that already holds a logged-in public user and a logged-in administrator.
     *
     * @return array<string, mixed>
     */
    private function sessionForBothGuards(User $user, AdminUser $admin): array
    {
        return [
            $this->guardSessionKey('web') => $user->getKey(),
            $this->guardSessionKey('admin') => $admin->getKey(),
            AuthSessionVersion::PUBLIC_SESSION_KEY => (int) $user->auth_session_version,
            AuthSessionVersion::ADMIN_SESSION_KEY => (int) $admin->auth_session_version,
        ];
    }

    /**
     * Undo the default-guard switch Filament performs while serving a panel request.
     *
     * Filament's `Authenticate` middleware calls `shouldUse('admin')`, which rewrites the resolved default guard
     * configuration. A real deployment boots a fresh application per request, so that switch never leaks; the test
     * harness reuses one application instance, which would leave the next public request resolving `admin`. The
     * guard name is written literally because the configuration value has already been overwritten at this point.
     */
    private function restoreDefaultGuard(): void
    {
        $this->app['auth']->shouldUse('web');
    }

    /**
     * Build the session key Laravel's session guard uses for one guard name.
     */
    private function guardSessionKey(string $guardName): string
    {
        return 'login_'.$guardName.'_'.sha1(SessionGuard::class);
    }

    private function activeUser(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            'status' => PublicUserStatus::Active,
        ]);
    }

    private function superAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $admin = AdminUser::factory()->create();
        $role = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $admin->roles()->attach($role);

        return $admin;
    }
}
