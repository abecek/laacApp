<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Auth\AdminAppAuthentication;
use App\Filament\Auth\AdminLogin;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_totp_secret_is_encrypted_at_rest_and_hidden_from_serialization(): void
    {
        $adminUser = AdminUser::factory()->create([
            'two_factor_secret' => 'TOTPSECRET123456',
            'two_factor_recovery_codes' => [Hash::make('recovery-code')],
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->assertNotSame('TOTPSECRET123456', $adminUser->getRawOriginal('two_factor_secret'));
        $this->assertSame('TOTPSECRET123456', $adminUser->getAppAuthenticationSecret());
        $this->assertArrayNotHasKey('two_factor_secret', $adminUser->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $adminUser->toArray());
    }

    public function test_enrollment_persists_only_confirmed_state_and_revokes_other_admin_sessions(): void
    {
        $adminUser = AdminUser::factory()->create();
        $this->actingAs($adminUser, 'admin');

        $provider = AdminAppAuthentication::make()->recoverable();
        $secret = $provider->generateSecret();

        $provider->saveSecret($adminUser, $secret);
        $provider->saveRecoveryCodes($adminUser, ['first-code', 'second-code']);

        $adminUser->refresh();

        $this->assertSame($secret, $adminUser->getAppAuthenticationSecret());
        $this->assertNotNull($adminUser->two_factor_enabled_at);
        $this->assertNotNull($adminUser->two_factor_confirmed_at);
        $this->assertSame(1, $adminUser->auth_session_version);
        $this->assertTrue(Hash::check('first-code', $adminUser->two_factor_recovery_codes[0]));
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::TwoFactorEnabled->value,
            'target_type' => 'admin_user',
            'target_id' => $adminUser->getKey(),
        ], 'app');
    }

    public function test_totp_challenge_blocks_password_only_login_and_accepts_current_code(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(AdminRoleSeeder::class);

        $provider = AdminAppAuthentication::make()->recoverable()->codeWindow(1);
        Filament::getPanel('admin')->multiFactorAuthentication([$provider]);

        $secret = $provider->generateSecret();
        $adminUser = AdminUser::factory()->create([
            'email' => 'mfa-admin@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple123!'),
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
        ]);
        $adminUser->roles()->attach(AdminRole::query()->where('key', 'super_admin')->sole());

        $component = Livewire::test(AdminLogin::class)
            ->fillForm([
                'email' => $adminUser->email,
                'password' => 'CorrectHorseBatteryStaple123!',
            ])
            ->call('authenticate')
            ->assertSet('userUndertakingMultiFactorAuthentication', fn (?string $value): bool => filled($value))
            ->assertSee('Enter the 6-digit code from the authenticator app')
            ->assertSee('Confirm sign in');

        $this->assertGuest('admin');

        $component
            ->set('data.multiFactor.app.code', '000000')
            ->call('authenticate')
            ->assertHasErrors(['data.multiFactor.app.code']);

        $this->assertGuest('admin');

        $component
            ->set('data.multiFactor.app.code', $provider->getCurrentCode($adminUser))
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($adminUser, 'admin');
    }

    public function test_recovery_code_is_single_use_and_audited(): void
    {
        $provider = AdminAppAuthentication::make()->recoverable();
        $adminUser = AdminUser::factory()->create([
            'two_factor_secret' => $provider->generateSecret(),
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [
                Hash::make('single-use-code'),
                Hash::make('unused-code'),
            ],
        ]);

        $this->assertTrue($provider->verifyRecoveryCode('single-use-code', $adminUser));
        $this->assertFalse($provider->verifyRecoveryCode('single-use-code', $adminUser->refresh()));
        $this->assertCount(1, $adminUser->refresh()->getAppAuthenticationRecoveryCodes() ?? []);
        $this->assertSame(
            1,
            AdminUserActivityEvent::query()
                ->where('activity_type', AdminUserActivityType::TwoFactorRecoveryCodeUsed)
                ->count(),
        );
    }

    public function test_same_totp_code_cannot_be_reused_within_its_time_step(): void
    {
        $provider = AdminAppAuthentication::make()->codeWindow(1);
        $secret = $provider->generateSecret();
        $code = $provider->getCurrentCode(
            AdminUser::factory()->create([
                'two_factor_secret' => $secret,
                'two_factor_enabled_at' => now(),
                'two_factor_confirmed_at' => now(),
            ]),
        );

        $this->assertTrue($provider->verifyCode($code, $secret, shouldPreventCodeReuse: true));
        $this->assertFalse($provider->verifyCode($code, $secret, shouldPreventCodeReuse: true));
    }

    public function test_emergency_cli_reset_clears_mfa_and_revokes_sessions(): void
    {
        $adminUser = AdminUser::factory()->create([
            'email' => 'locked-admin@example.com',
            'auth_session_version' => 4,
            'two_factor_secret' => 'TOTPSECRET123456',
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('unused-code')],
        ]);

        $this->artisan('admin:two-factor:disable', [
            'email' => $adminUser->email,
            '--force' => true,
        ])->assertSuccessful();

        $adminUser->refresh();

        $this->assertNull($adminUser->getAppAuthenticationSecret());
        $this->assertNull($adminUser->two_factor_recovery_codes);
        $this->assertNull($adminUser->two_factor_enabled_at);
        $this->assertNull($adminUser->two_factor_confirmed_at);
        $this->assertSame(5, $adminUser->auth_session_version);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => null,
            'activity_type' => AdminUserActivityType::TwoFactorEmergencyReset->value,
            'target_id' => $adminUser->getKey(),
        ], 'app');
    }

    public function test_emergency_cli_reset_does_not_need_to_decrypt_a_secret_with_the_current_app_key(): void
    {
        $adminUser = AdminUser::factory()->create([
            'email' => 'key-loss-admin@example.com',
            'two_factor_secret' => 'SECRET-ENCRYPTED-BY-THE-LOST-KEY',
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('unused-code')],
        ]);

        app()->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));

        $this->artisan('admin:two-factor:disable', [
            'email' => $adminUser->email,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertNull($adminUser->refresh()->getRawOriginal('two_factor_secret'));
        $this->assertNull($adminUser->getRawOriginal('two_factor_recovery_codes'));
    }
}
