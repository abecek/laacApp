<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\RegisterPublicUser;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GameAccountReconstructionGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-driver.server_key', 'primary');
    }

    public function test_registration_cannot_claim_a_nickname_awaiting_reconstruction(): void
    {
        $this->pendingRecord(GameAccountReconstructionStatus::Ready);

        $errors = $this->registrationErrors(['nickname' => 'legacyplayer']);

        $this->assertArrayHasKey('nickname', $errors);
        $this->assertStringContainsString('existing game account', $errors['nickname'][0]);
        $this->assertSame(0, User::query()->count());
    }

    public function test_registration_cannot_claim_an_address_awaiting_reconstruction(): void
    {
        $this->pendingRecord(GameAccountReconstructionStatus::LinkSent);

        $errors = $this->registrationErrors(['email' => 'LEGACY@example.com']);

        $this->assertArrayHasKey('email', $errors);
        $this->assertSame(0, User::query()->count());
    }

    public function test_the_guard_applies_even_when_game_account_integration_is_disabled(): void
    {
        config()->set('game-account.enabled', false);
        $this->pendingRecord(GameAccountReconstructionStatus::Conflict);

        $errors = $this->registrationErrors(['nickname' => 'Legacyplayer']);

        $this->assertArrayHasKey('nickname', $errors);
    }

    public function test_terminal_records_do_not_reserve_an_identity(): void
    {
        $this->pendingRecord(GameAccountReconstructionStatus::Revoked);

        $errors = $this->registrationErrors(['nickname' => 'Legacyplayer', 'email' => 'legacy@example.com']);

        $this->assertSame([], $errors, 'A revoked reconstruction is an explicit decision to stop offering it.');
        $this->assertSame(1, User::query()->count());
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, list<string>>
     */
    private function registrationErrors(array $overrides): array
    {
        try {
            $this->app->make(RegisterPublicUser::class)->register([
                'nickname' => $overrides['nickname'] ?? 'Unrelated',
                'email' => $overrides['email'] ?? 'unrelated@example.com',
                'password' => 'RegistrationPassword123!',
                'password_confirmation' => 'RegistrationPassword123!',
                'country_code' => 'PL',
                'gender' => 'male',
                'viewed_agreement_versions' => [],
                'accepted_agreement_versions' => [],
            ]);

            return [];
        } catch (ValidationException $exception) {
            /** @var array<string, list<string>> $errors */
            $errors = $exception->errors();

            return $errors;
        }
    }

    private function pendingRecord(GameAccountReconstructionStatus $status): GameAccountReconstruction
    {
        return GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => '42',
            'account_name' => 'Legacyplayer',
            'account_name_normalized' => 'legacyplayer',
            'email' => 'Legacy@Example.com',
            'email_normalized' => 'legacy@example.com',
            'privileged' => false,
            'status' => $status,
            'imported_at' => now(),
            'last_imported_at' => now(),
        ]);
    }
}
