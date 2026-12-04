<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RecoveryKeyGenerator;
use App\Application\Account\RecoveryKeyLookupDigester;
use App\Application\Auth\ActivatePendingPublicTwoFactorResets;
use App\Application\Auth\CancelPublicTwoFactorReset;
use App\Application\Auth\PendingPublicTwoFactorEnrollment;
use App\Application\Auth\PublicTwoFactorAuthenticator;
use App\Application\Auth\RequestPublicTwoFactorReset;
use App\Domain\Auth\PublicTwoFactorResetStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Livewire\Public\Account\PublicTwoFactorManager;
use App\Livewire\Public\Auth\LoginForm;
use App\Models\Auth\UserTwoFactorResetRequest;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PragmaRX\Google2FAQRCode\Google2FA;
use RuntimeException;
use Tests\TestCase;

final class PublicTwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_login_stops_at_totp_and_current_code_completes_authentication(): void
    {
        $this->enablePublicTwoFactor();
        [$user, $secret] = $this->enrolledUser();

        $component = Livewire::test(LoginForm::class)
            ->set('identifier', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertSet('needsTwoFactor', true)
            ->assertSee('Open your authenticator app');

        $this->assertGuest('web');

        $component
            ->set('twoFactorCode', '000000')
            ->call('verifyTwoFactor')
            ->assertHasErrors(['twoFactorCode']);

        $this->assertGuest('web');

        $component
            ->set('twoFactorCode', app(Google2FA::class)->getCurrentOtp($secret))
            ->call('verifyTwoFactor')
            ->assertHasNoErrors()
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_totp_code_cannot_be_replayed_and_recovery_code_is_single_use(): void
    {
        $this->enablePublicTwoFactor();
        [$user, $secret] = $this->enrolledUser([
            'two_factor_recovery_codes' => [Hash::make('RECOVERY-CODE')],
        ]);
        $authenticator = app(PublicTwoFactorAuthenticator::class);
        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $this->assertTrue($authenticator->verifyCode($user, $code));
        $this->assertFalse($authenticator->verifyCode($user->refresh(), $code));
        $this->assertTrue($authenticator->verifyRecoveryCode($user->refresh(), 'recovery-code'));
        $this->assertFalse($authenticator->verifyRecoveryCode($user->refresh(), 'recovery-code'));
    }

    public function test_single_use_recovery_code_can_complete_the_public_login_challenge(): void
    {
        $this->enablePublicTwoFactor();
        [$user] = $this->enrolledUser([
            'two_factor_recovery_codes' => [Hash::make('LOGIN-RECOVERY-CODE')],
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->set('useRecoveryCode', true)
            ->set('twoFactorCode', 'login-recovery-code')
            ->call('verifyTwoFactor')
            ->assertHasNoErrors()
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame([], $user->refresh()->two_factor_recovery_codes);
    }

    public function test_totp_login_redirects_pending_game_account_activation_to_security(): void
    {
        $this->enablePublicTwoFactor();
        [$user, $secret] = $this->enrolledUser();
        UserGameAccountLink::query()->create([
            'user_id' => $user->getKey(),
            'server_key' => 'primary',
            'driver_key' => 'test-driver',
            'driver_profile' => 'test-profile',
            'external_account_id' => '901',
            'status' => GameAccountLinkStatus::PendingEmailVerification,
        ]);

        Livewire::test(LoginForm::class)
            ->set('identifier', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->set('twoFactorCode', app(Google2FA::class)->getCurrentOtp($secret))
            ->call('verifyTwoFactor')
            ->assertHasNoErrors()
            ->assertRedirect(route('account.security'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_global_switch_bypasses_but_does_not_delete_existing_public_enrollment(): void
    {
        config()->set('public-two-factor.enabled', false);
        config()->set('public-two-factor.required', true);
        [$user] = $this->enrolledUser();

        Livewire::test(LoginForm::class)
            ->set('identifier', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertSet('needsTwoFactor', false)
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue($user->refresh()->hasPublicTwoFactorAuthentication());
    }

    public function test_authenticated_user_can_confirm_enrollment_and_secret_is_encrypted_at_rest(): void
    {
        Notification::fake();
        $this->enablePublicTwoFactor();
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $component = Livewire::test(PublicTwoFactorManager::class)
            ->set('password', 'password')
            ->call('beginSetup')
            ->assertSet('setupActive', true);

        $document = new \DOMDocument;
        $document->loadHTML($component->html(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $qrImage = (new \DOMXPath($document))->query('//img[starts-with(@src, "data:image/")]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $qrImage);
        $this->assertSame('224', $qrImage->getAttribute('width'));
        $this->assertSame('224', $qrImage->getAttribute('height'));

        $secret = app(PendingPublicTwoFactorEnrollment::class)->secretFor((int) $user->getKey());
        $this->assertIsString($secret);

        $component
            ->set('setupCode', app(Google2FA::class)->getCurrentOtp($secret))
            ->call('confirmSetup')
            ->assertSet('setupActive', false)
            ->assertSet('generatedRecoveryCodes', fn (array $codes): bool => count($codes) === 10);

        $user->refresh();
        $this->assertTrue($user->hasPublicTwoFactorAuthentication());
        $this->assertNotSame($secret, $user->getRawOriginal('two_factor_secret'));
        $this->assertSame($secret, $user->getAttribute('two_factor_secret'));
        $this->assertSame(1, $user->auth_session_version);
    }

    public function test_required_policy_redirects_unenrolled_session_to_setup_but_allows_enrolled_user(): void
    {
        $this->enablePublicTwoFactor(required: true);
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->withSession(['public_auth_session_version' => 0])
            ->get('/account')
            ->assertRedirect('/account/two-factor');

        [$enrolled] = $this->enrolledUser();
        $this->actingAs($enrolled, 'web')
            ->withSession(['public_auth_session_version' => 0])
            ->get('/account')
            ->assertOk();
    }

    public function test_recovery_key_requests_delayed_reset_and_due_batch_revokes_public_sessions(): void
    {
        Notification::fake();
        $this->enablePublicTwoFactor();
        config()->set('accounts.recovery_key.usage_cooldown_days', 0);
        config()->set('public-two-factor.reset_delay_minutes', 15);
        [$user] = $this->enrolledUser();
        $recoveryKey = app(RecoveryKeyGenerator::class)->generate();
        $lookup = app(RecoveryKeyLookupDigester::class)->current($recoveryKey);
        $user->forceFill([
            'recovery_key_hash' => Hash::make($recoveryKey),
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_generated_at' => now(),
        ])->save();

        $request = app(RequestPublicTwoFactorReset::class)->request($recoveryKey, '127.0.0.1');

        $this->assertSame(PublicTwoFactorResetStatus::Pending, $request->status);
        $this->assertTrue($user->refresh()->hasPublicTwoFactorAuthentication());

        $this->travel(16)->minutes();
        $summary = app(ActivatePendingPublicTwoFactorResets::class)->activateBatch();

        $this->assertSame(1, $summary['completed']);
        $this->assertFalse($user->refresh()->hasPublicTwoFactorAuthentication());
        $this->assertSame(1, $user->auth_session_version);
        $this->assertSame(PublicTwoFactorResetStatus::Completed, $request->refresh()->status);
    }

    public function test_security_email_token_can_cancel_pending_reset(): void
    {
        $user = User::factory()->create();
        $token = 'known-security-token';
        $request = UserTwoFactorResetRequest::query()->create([
            'user_id' => $user->getKey(),
            'status' => PublicTwoFactorResetStatus::Pending,
            'security_token_hash' => hash('sha256', $token),
            'requested_at' => now(),
            'activates_at' => now()->addMinutes(15),
        ]);

        $this->assertTrue(app(CancelPublicTwoFactorReset::class)->cancel($request, $token));
        $this->assertSame(PublicTwoFactorResetStatus::Cancelled, $request->refresh()->status);
        $this->assertFalse(app(CancelPublicTwoFactorReset::class)->cancel($request, $token));
    }

    public function test_failed_reset_email_restores_recovery_key_usage_and_cancels_request(): void
    {
        $this->enablePublicTwoFactor();
        config()->set('accounts.recovery_key.usage_cooldown_days', 30);
        [$user] = $this->enrolledUser();
        $recoveryKey = app(RecoveryKeyGenerator::class)->generate();
        $lookup = app(RecoveryKeyLookupDigester::class)->current($recoveryKey);
        $previousLastUsedAt = now()->subDays(31)->startOfSecond();
        $user->forceFill([
            'recovery_key_hash' => Hash::make($recoveryKey),
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_generated_at' => now(),
            'recovery_key_last_used_at' => $previousLastUsedAt,
        ])->save();
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Mail unavailable'));

        try {
            app(RequestPublicTwoFactorReset::class)->request($recoveryKey, '127.0.0.1');
            $this->fail('The notification failure should be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Mail unavailable', $exception->getMessage());
        }

        $this->assertSame(
            $previousLastUsedAt->getTimestamp(),
            $user->refresh()->recovery_key_last_used_at?->getTimestamp(),
        );
        $this->assertSame(
            PublicTwoFactorResetStatus::Cancelled,
            UserTwoFactorResetRequest::query()->sole()->status,
        );
    }

    private function enablePublicTwoFactor(bool $required = false): void
    {
        config()->set('public-two-factor.enabled', true);
        config()->set('public-two-factor.required', $required);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{User, string}
     */
    private function enrolledUser(array $overrides = []): array
    {
        $secret = app(Google2FA::class)->generateSecretKey(16);
        $user = User::factory()->create(array_merge([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => now(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [],
        ], $overrides));

        return [$user, $secret];
    }
}
