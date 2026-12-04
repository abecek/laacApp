<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\Events\PublicUserRegistered;
use App\Application\Account\RegisterPublicUser;
use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ProvisionGameAccountForUser;
use App\Application\GameDriver\GameDriverRegistry;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\Contracts\GameAccountProvisionerInterface;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountProvisioningCredentialState;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Domain\GameAccount\GameAccountProvisioningResult;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverApiVersion;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicUserRegistrationActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('game-account.enabled', false);
    }

    public function test_it_registers_a_pending_public_user_without_a_game_link_when_integration_is_disabled(): void
    {
        Event::fake();
        Exceptions::fake();

        $user = $this->registerPublicUser()->register($this->validRegistrationInput());

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('app', $user->getConnectionName());
        $this->assertSame('Knight_2026', $user->nickname);
        $this->assertSame('knight@example.com', $user->email);
        $this->assertSame(PublicUserStatus::PendingEmailVerification, $user->getAttribute('status'));
        $this->assertNull($user->email_verified_at);
        $this->assertSame('PL', $user->getAttribute('country_code'));
        $this->assertSame('male', $user->getAttribute('gender'));
        $this->assertSame('+48', $user->getAttribute('phone_country_code'));
        $this->assertSame('123456789', $user->getAttribute('phone_number'));
        $this->assertSame('+48123456789', $user->getAttribute('phone_e164'));
        $this->assertTrue($user->gameAccountLinks()->doesntExist());
        $this->assertTrue(Hash::check('CorrectHorseBatteryStaple123!', $user->password));

        Event::assertDispatched(PublicUserRegistered::class);
        Exceptions::assertNotReported(AccountMakerSetupException::class);
    }

    /** @return array<string, array{string, string, string}> */
    public static function incompleteGameSetup(): array
    {
        return [
            'default null driver' => ['null', 'auto', 'GAME_ACCOUNT_INTEGRATION_ENABLED=false'],
            'unknown profile' => ['tfs', 'not-installed', 'GAME_DRIVER_PROFILE'],
            'missing runtime credentials' => ['tfs', 'tfs-1.6', 'GAME_DB_RUNTIME_USERNAME'],
        ];
    }

    #[DataProvider('incompleteGameSetup')]
    public function test_registration_logs_setup_guidance_only_for_the_operator(
        string $driver, string $profile, string $expectedHint,
    ): void {
        config(['game-account.enabled' => true, 'game-account.block_unverified_login' => false,
            'game-driver.driver' => $driver, 'game-driver.profile' => $profile,
            'game-account.runtime_connection_name' => 'setup_test',
            'database.connections.setup_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'username' => '']]);
        $entries = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$entries): void {
            if (($event->context['event'] ?? null) === 'game_account.setup_failed') {
                $entries[] = $event;
            }
        });
        $input = $this->validRegistrationInput();
        try {
            $this->registerPublicUser()->register($input);
            $this->fail('Expected registration to stop before creating the portal identity.');
        } catch (ValidationException $exception) {
            $this->assertSame(['Account creation is temporarily unavailable. Please try again later.'],
                $exception->errors()['registration']);
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertCount(1, $entries);
        $this->assertSame('error', $entries[0]->level);
        $this->assertSame(AccountMakerSetupException::class, $entries[0]->context['exceptionClass']);
        $this->assertStringContainsString($expectedHint, $entries[0]->context['message']);
        $logged = json_encode($entries[0]->context, JSON_THROW_ON_ERROR);
        foreach (['email', 'nickname', 'password'] as $sensitive) {
            $this->assertStringNotContainsString($input[$sensitive], $logged);
        }
    }

    public function test_it_preserves_phone_formatting_and_stores_a_canonical_e164_number(): void
    {
        $user = $this->registerPublicUser()->register($this->validRegistrationInput([
            'phone_country_code' => '+1',
            'phone_number' => ' (212) 555-0123 ',
        ]));

        $this->assertSame('(212) 555-0123', $user->getAttribute('phone_number'));
        $this->assertSame('+12125550123', $user->getAttribute('phone_e164'));
    }

    public function test_disabled_integration_never_touches_the_game_database(): void
    {
        config()->set('database.connections.game.database', 'missing_game_database_for_registration_test');
        config()->set('database.connections.game_runtime.database', 'missing_game_database_for_registration_test');

        $user = $this->registerPublicUser()->register($this->validRegistrationInput([
            'nickname' => 'NoGameWrite',
            'email' => 'nogamewrite@example.com',
        ]));

        $this->assertTrue($user->gameAccountLinks()->doesntExist());
        $this->assertSame(0, GameAccountOperation::query()->count());
    }

    public function test_enabled_integration_provisions_and_links_the_game_account_synchronously(): void
    {
        $driver = new RecordingGameAccountDriver('123');
        $this->enableGameAccountIntegration($driver);

        $user = $this->registerPublicUser()->register($this->validRegistrationInput([
            'nickname' => 'ProvisionedKnight',
            'email' => 'provisioned@example.com',
        ]));

        $link = UserGameAccountLink::query()->whereBelongsTo($user)->sole();
        $operation = GameAccountOperation::query()->whereBelongsTo($user)->sole();

        $this->assertSame('123', $link->external_account_id);
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
        $this->assertNotSame('', $operation->idempotency_key);
        $this->assertTrue($driver->wasCalled);
        $this->assertInstanceOf(GameAccountProvisioningRequest::class, $driver->receivedRequest);
        $this->assertSame('ProvisionedKnight', $driver->receivedRequest->nickname);
        $this->assertSame('provisioned@example.com', $driver->receivedRequest->email);
        $this->assertSame('CorrectHorseBatteryStaple123!', $driver->receivedRequest->plainPassword);
        $this->assertSame(
            GameAccountProvisioningCredentialState::Active,
            $driver->receivedRequest->credentialState,
        );
        $this->assertSame($operation->idempotency_key, $driver->receivedRequest->idempotencyKey);
    }

    public function test_failed_game_provisioning_returns_a_safe_validation_error_and_rolls_back_laac_identity(): void
    {
        Event::fake();
        $driver = new RecordingGameAccountDriver(null, GameAccountFailureCategory::SourceUnavailable);
        $this->enableGameAccountIntegration($driver);

        try {
            $this->registerPublicUser()->register($this->validRegistrationInput());
            $this->fail('Expected game provisioning to fail.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['Account creation is temporarily unavailable. Please try again later.'],
                $exception->errors()['registration'],
            );
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, UserGameAccountLink::query()->count());
        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountOperationStatus::Failed, $operation->status);
        Event::assertNotDispatched(PublicUserRegistered::class);
    }

    public function test_login_block_fails_closed_when_the_driver_cannot_provision_pending_credentials(): void
    {
        $driver = new RecordingGameAccountDriver('124');
        $this->enableGameAccountIntegration($driver);
        config()->set('game-account.block_unverified_login', true);

        try {
            $this->registerPublicUser()->register($this->validRegistrationInput());
            $this->fail('Expected unsupported provisional credentials to reject registration.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['Account creation is temporarily unavailable. Please try again later.'],
                $exception->errors()['registration'],
            );
        }

        $this->assertFalse($driver->wasCalled);
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, GameAccountOperation::query()->count());
    }

    public function test_only_a_game_committed_laac_journal_entry_can_resume_provisioning(): void
    {
        $driver = new RecordingGameAccountDriver('777');
        $this->enableGameAccountIntegration($driver);
        $provisioner = $this->app->make(ProvisionGameAccountForUser::class);

        $first = $provisioner->provision(
            'ResumableKnight',
            'resumable@example.com',
            'CorrectHorseBatteryStaple123!',
        );
        $second = $provisioner->provision(
            'ResumableKnight',
            'resumable@example.com',
            'CorrectHorseBatteryStaple123!',
        );

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame($first->operation->getKey(), $second->operation->getKey());
        $this->assertSame(1, $driver->callCount);
        $this->assertSame(GameAccountOperationStatus::GameCommitted, $second->operation->status);
    }

    public function test_completed_registration_journal_returns_a_validation_error_after_identity_deletion(): void
    {
        $driver = new RecordingGameAccountDriver('778');
        $this->enableGameAccountIntegration($driver);
        $input = $this->validRegistrationInput([
            'nickname' => 'PreviouslyLinkedKnight',
            'email' => 'previously-linked@example.com',
        ]);
        $user = $this->registerPublicUser()->register($input);
        $user->delete();

        try {
            $this->registerPublicUser()->register($input);
            $this->fail('Expected the completed game-account journal to block identity re-creation.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['This game account is already linked to a LAAC identity.'],
                $exception->errors()['nickname'],
            );
        }

        $this->assertSame(1, $driver->callCount);
        $this->assertSame(0, User::query()->count());
        $operation = GameAccountOperation::query()->sole();
        $this->assertSame(GameAccountOperationStatus::Completed, $operation->status);
        $this->assertSame($user->getKey(), $operation->user_id);
        $this->assertNotNull($operation->game_account_link_id);
    }

    private function enableGameAccountIntegration(RecordingGameAccountDriver $driver): void
    {
        config()->set('game-account.enabled', true);
        config()->set('database.connections.game_runtime.username', 'runtime-test');
        config()->set('game-driver.driver', 'registration-test');
        config()->set('game-driver.profile', 'registration-test-v1');
        $this->app->make(GameDriverRegistry::class)->register(
            'registration-test',
            static fn (string $profile): GameDriverInterface => $driver,
        );
    }

    private function registerPublicUser(): RegisterPublicUser
    {
        return $this->app->make(RegisterPublicUser::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validRegistrationInput(array $overrides = []): array
    {
        return array_merge([
            'nickname' => 'Knight_2026',
            'email' => 'knight@example.com',
            'password' => 'CorrectHorseBatteryStaple123!',
            'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            'country_code' => 'PL',
            'gender' => 'male',
            'phone_country_code' => '+48',
            'phone_number' => '123456789',
        ], $overrides);
    }
}

final class RecordingGameAccountDriver implements GameAccountProvisionerInterface, GameDriverInterface
{
    public bool $wasCalled = false;

    public int $callCount = 0;

    public ?GameAccountProvisioningRequest $receivedRequest = null;

    public function __construct(
        private readonly ?string $externalAccountId,
        private readonly ?GameAccountFailureCategory $failureCategory = null,
    ) {}

    public function descriptor(): GameDriverDescriptor
    {
        return new GameDriverDescriptor(
            'registration-test',
            'Registration test driver',
            'tests/registration-driver',
            '1.0.0',
            GameDriverApiVersion::CURRENT,
            'registration-test-v1',
            [GameDriverCapability::AccountCreate],
        );
    }

    public function provision(GameAccountProvisioningRequest $request): GameAccountProvisioningResult
    {
        $this->wasCalled = true;
        $this->callCount++;
        $this->receivedRequest = $request;

        if ($this->failureCategory instanceof GameAccountFailureCategory) {
            throw new GameAccountOperationException($this->failureCategory, 'Controlled provisioning failure.');
        }

        return new GameAccountProvisioningResult((string) $this->externalAccountId);
    }
}
