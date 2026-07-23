<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Filament\Auth\AdminLogin;
use App\Filament\Auth\AdminLoginResponse;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_activation_admin_sees_activation_message_after_correct_password(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $adminUser = AdminUser::factory()->create([
            'email' => 'pending-admin@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
            'status' => AdminUserStatus::PendingActivation,
            'email_verified_at' => null,
        ]);

        Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => 'pending-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertSee('This admin account is not activated yet. Please check your email.');

        $this->assertGuest('admin');
    }

    public function test_wrong_admin_password_still_uses_generic_failure_message(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $adminUser = AdminUser::factory()->create([
            'email' => 'active-admin@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
        ]);

        Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => 'active-admin@example.com',
                'password' => 'WrongPassword123!',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertSee('These credentials do not match our records.');

        $this->assertGuest('admin');
    }

    public function test_active_admin_with_correct_password_can_still_login(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create([
            'email' => 'active-admin@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
        ]);
        $adminUser->roles()->attach($this->superAdminRole());

        Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => 'active-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($adminUser, 'admin');
    }

    public function test_admin_login_renders_turnstile_when_its_purpose_is_protected(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->configureAdminLoginTurnstile();

        Livewire::test(AdminLogin::class)
            ->assertSee('humanChallengeWidget')
            ->assertSee('public-admin-login-site-key')
            ->assertSee('admin-login')
            ->assertSee("language: 'en'", false);
    }

    public function test_protected_admin_login_requires_and_verifies_turnstile_before_authentication(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(AdminRoleSeeder::class);
        $this->configureAdminLoginTurnstile();

        $adminUser = AdminUser::factory()->create([
            'email' => 'turnstile-admin@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
        ]);
        $adminUser->roles()->attach($this->superAdminRole());

        Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => 'turnstile-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
            ])
            ->call('authenticate')
            ->assertHasErrors(['humanChallengeToken']);

        $this->assertGuest('admin');

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'admin-login',
                'hostname' => 'laac.test',
            ]),
        ]);

        Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => 'turnstile-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
            ])
            ->set('humanChallengeToken', 'admin-login-token')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertSet('humanChallengeToken', '')
            ->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($adminUser, 'admin');
        Http::assertSentCount(1);
    }

    public function test_admin_login_response_ignores_panel_root_intended_url(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($this->superAdminRole());
        $this->actingAs($adminUser, 'admin');

        $response = app(AdminLoginResponse::class)
            ->toResponse($this->requestWithIntendedUrl(url('/admin')));

        $this->assertStringEndsWith('/admin/dashboard', $response->getTargetUrl());
    }

    public function test_active_admin_without_dashboard_permission_redirects_to_first_reachable_admin_page(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create([
            'email' => 'content-admin@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
        ]);
        $adminUser->roles()->attach($this->adminUsersRole()->getKey());

        Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => 'content-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/admin-users');
    }

    private function superAdminRole(): AdminRole
    {
        return AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();
    }

    private function adminUsersRole(): AdminRole
    {
        $role = AdminRole::query()->create([
            'key' => 'admin_users_only',
            'name' => 'Admin Users Only',
            'description' => 'Can enter the panel and view admin users without dashboard access.',
        ]);

        $role->permissions()->attach(
            AdminPermission::query()
                ->whereIn('key', [
                    AdminPermissionKey::AdminAccess->value,
                    AdminPermissionKey::AdminUsersView->value,
                ])
                ->pluck('id')
                ->all(),
        );

        return $role;
    }

    private function requestWithIntendedUrl(string $intendedUrl): Request
    {
        $request = Request::create('/admin/login', 'POST');
        $request->setLaravelSession(app('session.store'));
        $request->session()->put('url.intended', $intendedUrl);

        return $request;
    }

    private function configureAdminLoginTurnstile(): void
    {
        config()->set([
            'human-challenge.provider' => 'turnstile',
            'human-challenge.protected_purposes' => ['admin-login'],
            'human-challenge.turnstile.site_key' => 'public-admin-login-site-key',
            'human-challenge.turnstile.secret_key' => 'private-admin-login-secret-key',
            'human-challenge.turnstile.allowed_hostnames' => ['laac.test'],
        ]);
    }
}
