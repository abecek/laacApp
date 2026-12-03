<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Admin\RunAdminSmtpDiagnostic;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\ItemShop\Payments\Stripe\TestStripeConnection;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Filament\Pages\SystemStatus;
use App\Infrastructure\Release\LaacVersion;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AdminPanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_admin_login_and_dashboard_urls_are_registered(): void
    {
        $this->withoutVite();

        $this->get('/admin/login')
            ->assertOk();

        $this->get('/admin/dashboard')
            ->assertRedirect('/admin/login');
    }

    public function test_public_user_session_cannot_access_admin_dashboard(): void
    {
        $publicUser = User::factory()->create();

        $this->actingAs($publicUser)
            ->get('/admin/dashboard')
            ->assertRedirect('/admin/login');
    }

    public function test_active_super_admin_can_access_admin_dashboard(): void
    {
        $adminUser = $this->superAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee(app(LaacVersion::class)->current())
            ->assertSee('href="https://github.com/abecek/laacApp/"', false);
    }

    public function test_active_super_admin_can_access_foundation_admin_pages(): void
    {
        $adminUser = $this->superAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/system-status')
            ->assertOk()
            ->assertSee('Recovery-key lookup: configured')
            ->assertSee('Integration: disabled')
            ->assertSee('fi-color-success', false)
            ->assertSee('Recovery-key generation, change, and use are available.');

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/admin-users')
            ->assertOk();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/admin-roles')
            ->assertOk();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/admin-permissions')
            ->assertOk();
    }

    public function test_system_status_reports_invalid_recovery_lookup_without_exposing_validation_details(): void
    {
        config()->set('accounts.recovery_key.lookup.current_key_id', 'private-key-id');
        config()->set('accounts.recovery_key.lookup.keys', '');

        $adminUser = $this->superAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/system-status')
            ->assertOk()
            ->assertSee('Recovery-key lookup: misconfigured')
            ->assertSee('fi-color-danger', false)
            ->assertSee(
                'Recovery-key generation, change, and use are unavailable until the lookup secret is '
                    .'configured in .env and the configuration cache is rebuilt.',
            )
            ->assertDontSee('private-key-id')
            ->assertDontSee('ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS');
    }

    public function test_system_status_warns_when_admin_two_factor_authentication_is_globally_disabled(): void
    {
        config()->set('admin-two-factor.enabled', false);

        $this->actingAs($this->superAdmin(), 'admin')
            ->get('/admin/system-status')
            ->assertOk()
            ->assertSee('Admin TOTP: globally disabled')
            ->assertSee('fi-color-warning', false)
            ->assertSee('Admin logins currently require only the primary credential.');
    }

    public function test_system_status_handles_game_driver_failure_without_hiding_its_safe_category(): void
    {
        config()->set('game-driver.driver', 'missing-driver');

        $this->actingAs($this->superAdmin(), 'admin')
            ->get('/admin/system-status')
            ->assertOk()
            ->assertSee('Driver: misconfigured')
            ->assertSee('Failure category: driver_not_registered.')
            ->assertDontSee(GameDriverOperationException::class);
    }

    public function test_system_status_shows_game_database_diagnostics_only_to_a_super_admin(): void
    {
        $adminUser = $this->superAdmin();
        $this->actingAs($adminUser, 'admin');

        Livewire::test(SystemStatus::class)
            ->assertActionHidden('testGameDatabaseSshTunnel')
            ->assertActionVisible('testGameDatabaseConnection')
            ->assertActionVisible('testPostfixEmailSending');

        config()->set('game-database.transport', 'ssh_tunnel');

        Livewire::test(SystemStatus::class)
            ->assertActionVisible('testGameDatabaseSshTunnel')
            ->assertActionVisible('testGameDatabaseConnection');
    }

    public function test_system_status_hides_game_database_diagnostics_from_a_non_super_admin(): void
    {
        $adminUser = $this->systemStatusAdmin();
        $this->actingAs($adminUser, 'admin');

        Livewire::test(SystemStatus::class)
            ->assertActionHidden('testGameDatabaseSshTunnel')
            ->assertActionHidden('testGameDatabaseConnection')
            ->assertActionHidden('testPostfixEmailSending')
            ->assertDontSee('Validate TFS configuration')
            ->call('validateCharacterCreation')
            ->assertForbidden();
    }

    public function test_system_status_super_admin_can_test_stripe_read_access_without_creating_a_payment(): void
    {
        $this->withoutVite();
        config([
            'item-shop.enabled' => true,
            'item-shop.payments.stripe.enabled' => true,
            'item-shop.payments.stripe.mode' => 'sandbox',
            'item-shop.payments.stripe.sandbox_key' => 'rk_test_example',
            'item-shop.payments.stripe.sandbox_webhook_secret' => 'whsec_example',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions?limit=1' => Http::response(['object' => 'list', 'data' => []]),
        ]);

        $this->actingAs($this->superAdmin(), 'admin')
            ->get('/admin/system-status?status-tab=features%3A%3Atab')->assertOk()
            ->assertSeeText('Test Stripe connection')
            ->assertDontSee('rk_test_example')->assertDontSee('whsec_example');
        Http::assertNothingSent();

        $action = TestAction::make('testStripeConnection')->schemaComponent('stripeStatus', 'content');
        Livewire::test(SystemStatus::class)->callAction($action)->assertNotified('Stripe connection passed');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('rk_test_example:')));
        $this->assertDatabaseCount('shop_point_payments', 0);
        $this->assertDatabaseCount('shop_point_entries', 0);
    }

    public function test_stripe_diagnostic_cannot_be_started_after_stripe_is_disabled(): void
    {
        $this->withoutVite();
        config([
            'item-shop.enabled' => true,
            'item-shop.payments.stripe.enabled' => true,
            'item-shop.payments.stripe.mode' => 'sandbox',
            'item-shop.payments.stripe.sandbox_key' => 'rk_test_example',
            'item-shop.payments.stripe.sandbox_webhook_secret' => 'whsec_example',
        ]);
        Http::fake();
        $this->actingAs($this->superAdmin(), 'admin');
        $action = TestAction::make('testStripeConnection')->schemaComponent('stripeStatus', 'content');
        $page = Livewire::test(SystemStatus::class)->assertActionVisible($action);

        config(['item-shop.payments.stripe.enabled' => false]);
        $page->call('mountAction', 'testStripeConnection', [], ['schemaComponent' => 'content.stripeStatus'])
            ->assertActionNotMounted();
        Livewire::test(SystemStatus::class)->assertDontSee('Test Stripe connection');
        Http::assertNothingSent();

        $this->expectException(AuthorizationException::class);
        app(TestStripeConnection::class)->run();
    }

    public function test_stripe_diagnostic_hides_when_disabled_and_rejects_non_super_admins(): void
    {
        $this->withoutVite();
        config(['item-shop.enabled' => true, 'item-shop.payments.stripe.enabled' => false]);
        Http::fake();
        $this->actingAs($this->superAdmin(), 'admin');
        Livewire::test(SystemStatus::class)->assertDontSee('Test Stripe connection');

        config(['item-shop.payments.stripe.enabled' => true]);
        $this->actingAs($this->systemStatusAdmin(), 'admin');
        Livewire::test(SystemStatus::class)->assertDontSee('Test Stripe connection');

        Http::assertNothingSent();
        $this->expectException(AuthorizationException::class);
        app(TestStripeConnection::class)->run();
    }

    public function test_system_status_shows_the_configured_cache_driver_and_redis_outages(): void
    {
        $this->actingAs($this->superAdmin(), 'admin');
        config()->set([
            'cache.default' => 'database',
            'database.redis.cache.url' => null,
            'database.redis.cache.host' => '/tmp/laac-test-no-redis.sock',
            'database.redis.cache.port' => 0,
        ]);

        $this->get('/admin/system-status')->assertOk()->assertSee('Cache: Database');

        config()->set('cache.default', 'redis');

        $this->get('/admin/system-status')
            ->assertOk()
            ->assertSee('Cache: Redis (unavailable)')
            ->assertDontSee('laac-test-no-redis.sock');
    }

    public function test_smtp_diagnostic_only_sends_to_the_initiating_admin_and_observes_the_cooldown(): void
    {
        $admin = $this->superAdmin();
        $transport = new ArrayTransport;
        app(MailManager::class)->extend('smtp', fn () => $transport);
        config()->set(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => null]);
        $this->actingAs($admin, 'admin');

        Livewire::test(SystemStatus::class)
            ->assertActionExists(
                'testPostfixEmailSending',
                fn (Action $action): bool => $action->getModalDescription()
                    === "Send one test email to {$admin->email} using the configured SMTP server.",
            )
            ->callAction('testPostfixEmailSending')
            ->assertNotified('Email test passed')
            ->callAction('testPostfixEmailSending')
            ->assertNotified('Email test did not pass');

        $this->assertCount(1, $transport->messages());
        $recipient = $transport->messages()->first()->getEnvelope()->getRecipients()[0];
        $this->assertSame($admin->email, $recipient->getAddress());

        $event = AdminUserActivityEvent::query()
            ->where('activity_type', AdminUserActivityType::SmtpSendingTested)
            ->sole();
        $this->assertSame($admin->getKey(), $event->actor_admin_user_id);
        $this->assertSame(['result' => 'accepted'], $event->context);
    }

    public function test_smtp_diagnostic_rejects_an_admin_without_the_super_admin_role(): void
    {
        $this->expectException(AuthorizationException::class);

        app(RunAdminSmtpDiagnostic::class)->run($this->systemStatusAdmin());
    }

    public function test_smtp_diagnostic_rejects_non_smtp_mailers_and_redacts_transport_errors(): void
    {
        $runner = app(RunAdminSmtpDiagnostic::class);
        config()->set('mail.default', 'log');

        $this->assertSame([
            'successful' => false,
            'message' => 'The default mailer must use SMTP to run this test.',
        ], $runner->run($this->superAdmin()));

        config()->set(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => null]);
        app(MailManager::class)->extend('smtp', function (): never {
            throw new RuntimeException('private SMTP connection details');
        });

        $this->assertSame([
            'successful' => false,
            'message' => 'LAAC could not send the test email. Check the application mail configuration and logs.',
        ], $runner->run($this->superAdmin()));
    }

    public function test_smtp_diagnostic_reports_a_safe_rejection_code_without_the_server_reply(): void
    {
        config()->set(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => null]);
        app(MailManager::class)->extend('smtp', function (): never {
            throw new TransportException('private SMTP server reply', 535);
        });

        $result = app(RunAdminSmtpDiagnostic::class)->run($this->superAdmin());

        $this->assertSame([
            'successful' => false,
            'message' => 'The SMTP server rejected the test email (SMTP 535). Check the mail logs.',
        ], $result);
        $this->assertSame(
            ['result' => 'smtp_rejected', 'failure_category' => 'smtp_535'],
            AdminUserActivityEvent::query()->where('activity_type', AdminUserActivityType::SmtpSendingTested)
                ->sole()->context,
        );
    }

    public function test_admin_user_detail_displays_assigned_roles(): void
    {
        $adminUser = $this->superAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get("/admin/admin-users/{$adminUser->getKey()}")
            ->assertOk()
            ->assertSee(AdminRoleKey::SuperAdmin->value);
    }

    public function test_active_admin_without_page_permissions_is_forbidden_from_foundation_admin_pages(): void
    {
        $adminUser = $this->panelAccessOnlyAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/system-status')
            ->assertForbidden();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/admin-users')
            ->assertForbidden();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/admin-roles')
            ->assertForbidden();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/admin-permissions')
            ->assertForbidden();
    }

    public function test_active_admin_without_page_permissions_uses_access_denied_as_panel_root(): void
    {
        $adminUser = $this->panelAccessOnlyAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin')
            ->assertRedirect('/admin/access-denied');

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/access-denied')
            ->assertOk()
            ->assertSee('No admin pages available')
            ->assertSee('Sign out');
    }

    public function test_authenticated_panel_root_uses_filament_redirect_to_dashboard(): void
    {
        $adminUser = $this->superAdmin();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin')
            ->assertRedirect('/admin/dashboard');
    }

    public function test_active_admin_without_admin_access_permission_is_denied(): void
    {
        $adminUser = AdminUser::factory()->create();

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/dashboard')
            ->assertForbidden();
    }

    public function test_inactive_admin_is_denied_even_with_super_admin_role(): void
    {
        $adminUser = $this->superAdmin([
            'status' => AdminUserStatus::Disabled,
        ]);

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/dashboard')
            ->assertForbidden();
    }

    public function test_pending_activation_admin_is_denied_even_with_super_admin_role(): void
    {
        $adminUser = $this->superAdmin([
            'status' => AdminUserStatus::PendingActivation,
        ]);

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/dashboard')
            ->assertForbidden();
    }

    /**
     * Create an admin with the initial super-admin role attached.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function superAdmin(array $attributes = []): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create($attributes);
        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $adminUser->roles()->attach($superAdminRole);

        return $adminUser;
    }

    private function panelAccessOnlyAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $role = AdminRole::query()->create([
            'key' => 'panel_access_only',
            'name' => 'Panel access only',
            'description' => 'Test role with only the panel-entry permission.',
        ]);
        $role->permissions()->attach(
            AdminPermission::query()
                ->where('key', AdminPermissionKey::AdminAccess->value)
                ->valueOrFail('id'),
        );
        $adminUser->roles()->attach($role);

        return $adminUser;
    }

    private function systemStatusAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $role = AdminRole::query()->create([
            'key' => 'system_status_operator',
            'name' => 'System status operator',
            'description' => 'Can view system status without running privileged connection diagnostics.',
        ]);
        $role->permissions()->attach(
            AdminPermission::query()
                ->whereIn('key', [
                    AdminPermissionKey::AdminAccess->value,
                    AdminPermissionKey::SystemStatusView->value,
                ])
                ->pluck('id'),
        );
        $adminUser->roles()->attach($role);

        return $adminUser;
    }
}
