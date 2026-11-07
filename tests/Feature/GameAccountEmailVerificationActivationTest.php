<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RegisterPublicUser;
use App\Application\Auth\CreateEmailVerificationToken;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ReconcileGameAccountLinks;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\Contracts\GameAccountLookupInterface;
use App\Domain\GameAccount\Contracts\GameAccountPasswordUpdaterInterface;
use App\Domain\GameAccount\Contracts\GameAccountProvisionerInterface;
use App\Domain\GameAccount\Contracts\PendingGameLoginBlockInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Domain\GameAccount\GameAccountPasswordChangeRequest;
use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameAccount\GameAccountProvisioningResult;
use App\Domain\GameAccount\GameAccountRecordData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Livewire\Public\Account\PendingGameAccountActivationForm;
use App\Livewire\Public\Auth\LoginForm;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class GameAccountEmailVerificationActivationTest extends TestCase
{
    use RefreshDatabase;

    private EmailVerificationGameDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->driver = new EmailVerificationGameDriver;
        config()->set('game-account.enabled', true);
        config()->set('game-account.block_unverified_login', true);
        config()->set('database.connections.game_runtime.username', 'runtime-test');
        config()->set('game-driver.driver', 'email-verification-test');
        config()->set('game-driver.profile', 'email-verification-test-v1');
        config()->set('game-driver.server_key', 'primary');
        app(GameDriverRegistry::class)->register(
            'email-verification-test',
            fn (string $profile): GameDriverInterface => $this->driver,
        );
    }

    public function test_enabled_login_block_provisions_a_pending_link_and_get_only_shows_confirmation(): void
    {
        $user = $this->registerUser();
        $token = app(CreateEmailVerificationToken::class)->create($user);
        $link = $user->gameAccountLinks()->sole();

        $this->assertSame(
            GameAccountProvisioningCredentialState::PendingEmailVerification,
            $this->driver->provisioningRequest?->credentialState,
        );
        $this->assertSame(GameAccountLinkStatus::PendingEmailVerification, $link->status);

        $this->get(route('verification.verify', [$user, $token->rawToken]))
            ->assertOk()
            ->assertSee('Verify Email and Activate Game Account')
            ->assertSee('Current password');

        $this->assertNull($user->refresh()->email_verified_at);
        $this->assertNull($token->token->refresh()->used_at);
        $this->assertNull($this->driver->passwordRequest);
    }

    public function test_wrong_password_does_not_consume_the_email_token_or_activate_either_identity(): void
    {
        $user = $this->registerUser();
        $token = app(CreateEmailVerificationToken::class)->create($user);

        $this->from(route('verification.verify', [$user, $token->rawToken]))
            ->post(route('verification.confirm', [$user, $token->rawToken]), [
                'password' => 'WrongPassword123!',
            ])
            ->assertRedirect(route('verification.verify', [$user, $token->rawToken]))
            ->assertSessionHasErrors('password');

        $this->assertNull($user->refresh()->email_verified_at);
        $this->assertNull($token->token->refresh()->used_at);
        $this->assertSame(
            GameAccountLinkStatus::PendingEmailVerification,
            $user->gameAccountLinks()->sole()->status,
        );
        $this->assertNull($this->driver->passwordRequest);
    }

    public function test_correct_password_verifies_laac_then_activates_the_reserved_game_credential(): void
    {
        $user = $this->registerUser();
        $token = app(CreateEmailVerificationToken::class)->create($user);

        $this->post(route('verification.confirm', [$user, $token->rawToken]), [
            'password' => 'CorrectHorseBatteryStaple123!',
        ])
            ->assertOk()
            ->assertSee('Email Verified')
            ->assertDontSee('game database is currently unavailable');

        $this->assertSame(PublicUserStatus::Active, $user->refresh()->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($token->token->refresh()->used_at);
        $this->assertSame(GameAccountLinkStatus::Active, $user->gameAccountLinks()->sole()->status);
        $this->assertSame('CorrectHorseBatteryStaple123!', $this->driver->passwordRequest?->plainPassword);
        $activation = GameAccountOperation::query()
            ->where('operation_type', GameAccountOperationType::ActivateCredentials)
            ->sole();
        $this->assertSame(GameAccountOperationStatus::Completed, $activation->status);
    }

    public function test_game_database_failure_keeps_the_verified_user_game_login_blocked_and_allows_retry(): void
    {
        $user = $this->registerUser();
        $token = app(CreateEmailVerificationToken::class)->create($user);
        $this->driver->activationFailure = GameAccountFailureCategory::SourceUnavailable;

        $this->post(route('verification.confirm', [$user, $token->rawToken]), [
            'password' => 'CorrectHorseBatteryStaple123!',
        ])
            ->assertOk()
            ->assertSee('Your email is verified')
            ->assertSee('game database is currently unavailable');

        $this->assertSame(PublicUserStatus::Active, $user->refresh()->status);
        $this->assertSame(
            GameAccountLinkStatus::PendingEmailVerification,
            $user->gameAccountLinks()->sole()->status,
        );
        $failedActivation = GameAccountOperation::query()
            ->where('operation_type', GameAccountOperationType::ActivateCredentials)
            ->sole();
        $this->assertSame(GameAccountOperationStatus::Failed, $failedActivation->status);

        Livewire::withQueryParams(['redirect' => route('account.dashboard')])
            ->test(LoginForm::class)
            ->set('identifier', 'pending-game@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('login')
            ->assertRedirect(route('account.security'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('account.security'))
            ->assertOk()
            ->assertSee('Game Account Activation');

        $this->driver->activationFailure = null;
        Livewire::test(PendingGameAccountActivationForm::class)
            ->assertSee('Game Account Activation')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->call('activate')
            ->assertSee('game account is active');

        $this->assertSame(GameAccountLinkStatus::Active, $user->gameAccountLinks()->sole()->status);
    }

    public function test_reconciliation_never_promotes_a_link_waiting_for_email_verification(): void
    {
        $user = $this->registerUser();

        $result = app(ReconcileGameAccountLinks::class)->reconcile();

        $this->assertSame(0, $result->checked);
        $this->assertSame(
            GameAccountLinkStatus::PendingEmailVerification,
            $user->gameAccountLinks()->sole()->status,
        );
    }

    private function registerUser(): User
    {
        return app(RegisterPublicUser::class)->register([
            'nickname' => 'PendingGameKnight',
            'email' => 'pending-game@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
            'phone_country_code' => '+48',
            'phone_number' => '123456789',
        ]);
    }
}

final class EmailVerificationGameDriver implements GameAccountLookupInterface, GameAccountPasswordUpdaterInterface, GameAccountProvisionerInterface, GameDriverInterface, PendingGameLoginBlockInterface
{
    public ?GameAccountProvisioningRequest $provisioningRequest = null;

    public ?GameAccountPasswordChangeRequest $passwordRequest = null;

    public ?GameAccountFailureCategory $activationFailure = null;

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            'email-verification-test',
            'Email verification test driver',
            'tests/email-verification-driver',
            '1.0.0',
            GameDriverApiVersion::CURRENT,
            'email-verification-test-v1',
            [
                GameDriverCapability::AccountLookup,
                GameDriverCapability::AccountCreate,
                GameDriverCapability::AccountPasswordChange,
                GameDriverCapability::AccountPendingEmailVerificationLoginBlock,
            ],
        );
    }

    public function provision(GameAccountProvisioningRequest $request): GameAccountProvisioningResult
    {
        $this->provisioningRequest = $request;

        return new GameAccountProvisioningResult('901');
    }

    public function updateGameAccountPassword(GameAccountPasswordChangeRequest $request): void
    {
        $this->passwordRequest = $request;

        if ($this->activationFailure instanceof GameAccountFailureCategory) {
            throw new GameAccountOperationException($this->activationFailure, 'Controlled activation failure.');
        }
    }

    public function findGameAccountByExternalId(string $externalAccountId): GameAccountRecordData
    {
        return new GameAccountRecordData($externalAccountId, 'PendingGameKnight', 'pending-game@example.com');
    }

    public function findGameAccountByNickname(string $nickname): GameAccountRecordData
    {
        return new GameAccountRecordData('901', $nickname, 'pending-game@example.com');
    }
}
