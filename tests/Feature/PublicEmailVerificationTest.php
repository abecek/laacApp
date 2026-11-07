<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RegisterPublicUser;
use App\Application\Auth\CreateEmailVerificationToken;
use App\Application\Auth\Notifications\PublicUserEmailVerificationNotification;
use App\Application\Auth\ResendPublicUserEmailVerification;
use App\Application\Auth\VerifyPublicUserEmail;
use App\Domain\Auth\PublicUserStatus;
use App\Livewire\Public\Auth\EmailVerificationResendForm;
use App\Livewire\Public\Auth\RegistrationForm;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PublicEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_dispatches_email_verification_notification(): void
    {
        Notification::fake();

        $user = $this->registerPublicUser()->register($this->validRegistrationInput());

        Notification::assertSentTo(
            $user,
            PublicUserEmailVerificationNotification::class,
            function (PublicUserEmailVerificationNotification $notification) use ($user): bool {
                $mailMessage = $notification->toMail($user);
                $rawToken = basename((string) parse_url((string) $mailMessage->actionUrl, PHP_URL_PATH));

                $this->assertNotSame('', $rawToken);
                $this->assertDatabaseHas('user_email_verification_tokens', [
                    'user_id' => $user->getKey(),
                    'token_hash' => hash('sha256', $rawToken),
                ]);
                $this->assertDatabaseMissing('user_email_verification_tokens', [
                    'token_hash' => $rawToken,
                ]);

                return true;
            },
        );
        $this->assertSame(1, UserEmailVerificationToken::query()->where('user_id', $user->getKey())->count());
    }

    public function test_email_verification_token_stores_hash_only_and_revokes_previous_active_tokens(): void
    {
        $user = User::factory()->unverified()->create();

        $firstToken = $this->createToken()->create($user);
        $secondToken = $this->createToken()->create($user);

        $firstToken->token->refresh();

        $this->assertNotSame($firstToken->rawToken, $firstToken->token->token_hash);
        $this->assertSame(hash('sha256', $firstToken->rawToken), $firstToken->token->token_hash);
        $this->assertDatabaseMissing('user_email_verification_tokens', [
            'token_hash' => $firstToken->rawToken,
        ]);
        $this->assertNotNull($firstToken->token->revoked_at);
        $this->assertNull($firstToken->token->used_at);
        $this->assertNull($secondToken->token->revoked_at);
    }

    public function test_valid_activation_link_verifies_pending_user_once(): void
    {
        $user = User::factory()->unverified()->create();
        $createdToken = $this->createToken()->create($user);

        $this->get(route('verification.verify', [$user, $createdToken->rawToken]))
            ->assertOk()
            ->assertSee('Email Verified')
            ->assertSee('Go to Login')
            ->assertSee(route('login.show'), false);

        $user->refresh();
        $createdToken->token->refresh();

        $this->assertSame(PublicUserStatus::Active->value, $user->getRawOriginal('status'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($createdToken->token->used_at);

        $this->get(route('verification.verify', [$user, $createdToken->rawToken]))
            ->assertOk()
            ->assertSee('Email Verified');
    }

    public function test_expired_revoked_and_cross_user_tokens_do_not_verify_email(): void
    {
        $firstUser = User::factory()->unverified()->create();
        $secondUser = User::factory()->unverified()->create();

        $expiredToken = $this->createToken()->create($firstUser);
        $expiredToken->token->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->get(route('verification.verify', [$firstUser, $expiredToken->rawToken]))
            ->assertOk()
            ->assertSee('This activation link has expired.');

        $revokedToken = $this->createToken()->create($firstUser);
        $this->createToken()->create($firstUser);

        $this->get(route('verification.verify', [$firstUser, $revokedToken->rawToken]))
            ->assertOk()
            ->assertSee('This activation link is invalid or has already been used.');

        $otherUserToken = $this->createToken()->create($firstUser);

        $this->get(route('verification.verify', [$secondUser, $otherUserToken->rawToken]))
            ->assertOk()
            ->assertSee('This activation link is invalid or has already been used.');

        $this->assertNull($secondUser->refresh()->email_verified_at);
    }

    public function test_verification_confirms_active_or_banned_email_without_changing_status(): void
    {
        foreach ([PublicUserStatus::Active, PublicUserStatus::Banned] as $status) {
            $user = User::factory()->unverified()->create(['status' => $status]);
            $token = $this->createToken()->create($user);
            $this->get(route('verification.verify', [$user, $token->rawToken]))
                ->assertOk()->assertSee('Email Verified')->assertDontSee('the account is now active');
            $this->assertSame($status, $user->refresh()->status);
            $this->assertNotNull($user->email_verified_at);
            $this->assertNotNull($token->token->refresh()->used_at);
        }
    }

    public function test_suspended_and_deleted_accounts_cannot_verify_email_or_receive_activation(): void
    {
        Notification::fake();
        foreach ([PublicUserStatus::Suspended, PublicUserStatus::Deleted] as $status) {
            $user = User::factory()->unverified()->create(['status' => $status]);
            $token = $this->createToken()->create($user);
            app(ResendPublicUserEmailVerification::class)->resend($user->email);
            $this->get(route('verification.verify', [$user, $token->rawToken]))
                ->assertOk()->assertSee('This activation link is invalid or has already been used.');
            $this->assertSame($status, $user->refresh()->status);
            $this->assertNull($user->email_verified_at);
            $this->assertNull($token->token->refresh()->used_at);
        }
        Notification::assertNothingSent();
    }

    public function test_unexpected_verification_failure_is_reported_without_exposing_details(): void
    {
        $user = User::factory()->unverified()->create();
        $verification = Mockery::mock(VerifyPublicUserEmail::class);
        /** @var Mockery\Expectation $expectation */
        $expectation = $verification->shouldReceive('verify');
        $expectation
            ->once()
            ->withArgs(fn (User $candidate, string $token): bool => $candidate->is($user) && $token === 'raw-token')
            ->andThrow(new RuntimeException('Sensitive infrastructure failure.'));
        $this->app->instance(VerifyPublicUserEmail::class, $verification);

        $this->get(route('verification.verify', [$user, 'raw-token']))
            ->assertOk()
            ->assertSee('Unable to verify this account right now. Please try again later.')
            ->assertDontSee('Sensitive infrastructure failure.');

        $this->assertNull($user->refresh()->email_verified_at);
    }

    public function test_resend_response_is_neutral_for_missing_verified_and_unverified_accounts(): void
    {
        Notification::fake();

        $pendingUser = User::factory()->unverified()->create(['email' => 'pending@example.com']);
        $activeUnverifiedUser = User::factory()->create([
            'email' => 'active-unverified@example.com',
            'status' => PublicUserStatus::Active,
            'email_verified_at' => null,
        ]);
        $verifiedUser = User::factory()->create([
            'email' => 'verified@example.com',
            'status' => PublicUserStatus::Active,
            'email_verified_at' => now(),
        ]);
        $suspendedUnverifiedUser = User::factory()->create([
            'email' => 'suspended-unverified@example.com',
            'status' => PublicUserStatus::Suspended,
            'email_verified_at' => null,
        ]);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'missing@example.com')
            ->call('resend')
            ->assertSee(ResendPublicUserEmailVerification::NEUTRAL_MESSAGE);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'verified@example.com')
            ->call('resend')
            ->assertSee(ResendPublicUserEmailVerification::NEUTRAL_MESSAGE);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'pending@example.com')
            ->call('resend')
            ->assertSee(ResendPublicUserEmailVerification::NEUTRAL_MESSAGE);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'active-unverified@example.com')
            ->call('resend')
            ->assertSee(ResendPublicUserEmailVerification::NEUTRAL_MESSAGE);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'suspended-unverified@example.com')
            ->call('resend')
            ->assertSee(ResendPublicUserEmailVerification::NEUTRAL_MESSAGE);

        Notification::assertSentTo($pendingUser, PublicUserEmailVerificationNotification::class);
        Notification::assertSentTo($activeUnverifiedUser, PublicUserEmailVerificationNotification::class);
        Notification::assertNotSentTo($verifiedUser, PublicUserEmailVerificationNotification::class);
        Notification::assertNotSentTo(
            $suspendedUnverifiedUser,
            PublicUserEmailVerificationNotification::class,
        );
    }

    public function test_authenticated_user_is_redirected_away_from_resend_verification_page(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'status' => PublicUserStatus::Active,
        ]);

        $this->actingAs($user)
            ->get(route('verification.resend.show'))
            ->assertRedirect(route('home'));
    }

    public function test_resend_cooldown_returns_retry_limit_error_without_sending_new_token(): void
    {
        Notification::fake();
        config()->set('accounts.email_verification.resend_cooldown_seconds', 600);

        $pendingUser = User::factory()->unverified()->create(['email' => 'cooldown@example.com']);
        $this->createToken()->create($pendingUser);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'cooldown@example.com')
            ->call('resend')
            ->assertSee('Too many attempts. Please try again later.');

        Notification::assertNothingSent();
        $this->assertSame(1, UserEmailVerificationToken::query()->where('user_id', $pendingUser->getKey())->count());
    }

    public function test_registration_and_resend_forms_are_rate_limited(): void
    {
        Cache::flush();
        config()->set('accounts.registration.rate_limit_per_minute', 1);
        config()->set('accounts.email_verification.resend_cooldown_seconds', 0);
        config()->set('accounts.email_verification.resend_rate_limit_per_minute', 1);

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'RateLimitOne')
            ->set('email', 'rate-limit-one@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->call('register')
            ->assertSee('Account created.');

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'RateLimitTwo')
            ->set('email', 'rate-limit-two@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->call('register')
            ->assertSee('Too many attempts. Please try again later.');

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'rate-limit-one@example.com')
            ->call('resend')
            ->assertSee(ResendPublicUserEmailVerification::NEUTRAL_MESSAGE);

        Livewire::test(EmailVerificationResendForm::class)
            ->set('email', 'rate-limit-one@example.com')
            ->call('resend')
            ->assertSee('Too many attempts. Please try again later.');
    }

    /**
     * Resolve token creation through the container to exercise production dependencies.
     */
    private function createToken(): CreateEmailVerificationToken
    {
        return $this->app->make(CreateEmailVerificationToken::class);
    }

    /**
     * Resolve public registration through the container to exercise the event listener path.
     */
    private function registerPublicUser(): RegisterPublicUser
    {
        return $this->app->make(RegisterPublicUser::class);
    }

    /**
     * Provide valid registration input with small per-test overrides.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validRegistrationInput(array $overrides = []): array
    {
        return array_merge([
            'nickname' => 'EmailVerifyKnight',
            'email' => 'email-verify-knight@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
            'phone_country_code' => '+48',
            'phone_number' => '123456789',
        ], $overrides);
    }
}
