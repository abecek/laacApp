<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\Events\PublicUserRegistered;
use App\Application\Account\RegisterPublicUser;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountProvisionerInterface;
use App\Domain\GameAccount\GameAccountProvisioningRequest;
use App\Infrastructure\GameAccount\NullGameAccountProvisioner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicUserRegistrationActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_registers_a_pending_public_user_in_the_app_database(): void
    {
        Event::fake();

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
        $this->assertNull($user->getAttribute('tfs_account_id'));
        $this->assertTrue(Hash::check('CorrectHorseBatteryStaple123!', $user->password));

        Event::assertDispatched(PublicUserRegistered::class);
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

    public function test_default_game_account_provisioner_does_not_touch_the_game_database(): void
    {
        $this->assertInstanceOf(
            NullGameAccountProvisioner::class,
            $this->app->make(GameAccountProvisionerInterface::class),
        );

        config()->set('database.connections.game.database', 'missing_game_database_for_registration_test');

        $user = $this->registerPublicUser()->register($this->validRegistrationInput([
            'nickname' => 'NoGameWrite',
            'email' => 'nogamewrite@example.com',
        ]));

        $this->assertNull($user->getAttribute('tfs_account_id'));
    }

    public function test_it_uses_the_game_account_provisioning_port_without_direct_game_database_access(): void
    {
        $fakeProvisioner = new RecordingGameAccountProvisioner(123);
        $this->app->instance(GameAccountProvisionerInterface::class, $fakeProvisioner);

        $user = $this->registerPublicUser()->register($this->validRegistrationInput([
            'nickname' => 'ProvisionedKnight',
            'email' => 'provisioned@example.com',
        ]));

        $this->assertSame(123, $user->getAttribute('tfs_account_id'));
        $this->assertTrue($fakeProvisioner->wasCalled);
        $this->assertInstanceOf(GameAccountProvisioningRequest::class, $fakeProvisioner->receivedRequest);
        $this->assertSame('ProvisionedKnight', $fakeProvisioner->receivedRequest->nickname);
        $this->assertSame('provisioned@example.com', $fakeProvisioner->receivedRequest->email);
        $this->assertSame('CorrectHorseBatteryStaple123!', $fakeProvisioner->receivedRequest->plainPassword);
    }

    /**
     * Resolve the action from Laravel's container so all production bindings are exercised.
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

class RecordingGameAccountProvisioner implements GameAccountProvisionerInterface
{
    public bool $wasCalled = false;

    public ?GameAccountProvisioningRequest $receivedRequest = null;

    /**
     * Store the request passed through the port so tests can prove the boundary is used.
     */
    public function __construct(
        private readonly ?int $tfsAccountId,
    ) {}

    /**
     * Return a controlled TFS account ID without connecting to the game database.
     */
    public function provision(GameAccountProvisioningRequest $request): ?int
    {
        $this->wasCalled = true;
        $this->receivedRequest = $request;

        return $this->tfsAccountId;
    }
}
