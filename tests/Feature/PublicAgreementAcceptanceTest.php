<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Consent\RequiredAgreementResolver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Consent\AgreementKey;
use App\Livewire\Public\Auth\RegistrationForm;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\User;
use Database\Seeders\AgreementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PublicAgreementAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_page_displays_current_server_rules_version_when_available(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);

        $this->get(route('register.show'))
            ->assertOk()
            ->assertSee('Server Rules')
            ->assertSee('Version 1.0');
    }

    public function test_registration_records_current_required_agreement_acceptance(): void
    {
        $this->seed(AgreementSeeder::class);

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'ConsentKnight')
            ->set('email', 'consent-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('acceptedServerRules', true)
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'consent-knight@example.com')->firstOrFail();
        $serverRulesVersion = $this->serverRulesVersion();

        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_id' => $serverRulesVersion->agreement_id,
            'agreement_version_id' => $serverRulesVersion->id,
        ]);
    }

    public function test_account_pages_redirect_to_required_agreement_gate_when_acceptance_is_missing(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $this->actingAs($this->activeUser());

        $this->get(route('account.dashboard'))
            ->assertRedirect(route('account.agreements.index'));

        $this->get(route('account.agreements.index'))
            ->assertOk()
            ->assertSee('Required Agreements')
            ->assertSee('Server Rules')
            ->assertSee('Version 1.0');
    }

    public function test_user_can_accept_missing_required_agreements_and_access_account_dashboard(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUser();
        $serverRulesVersion = $this->serverRulesVersion();

        $this->actingAs($user)
            ->post(route('account.agreements.accept'), [
                'agreement_versions' => [$serverRulesVersion->id],
            ])
            ->assertRedirect(route('account.dashboard'));

        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $serverRulesVersion->id,
        ]);

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('My Account');
    }

    public function test_theme_resolver_reports_missing_new_required_version_for_existing_user(): void
    {
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUser();
        $serverRulesVersion = $this->serverRulesVersion();

        $user->agreementAcceptances()->create([
            'agreement_id' => $serverRulesVersion->agreement_id,
            'agreement_version_id' => $serverRulesVersion->id,
            'accepted_at' => now(),
        ]);

        /** @var Agreement $serverRules */
        $serverRules = Agreement::query()->where('key', AgreementKey::SERVER_RULES)->firstOrFail();
        $serverRules->versions()->create([
            'version' => '1.1',
            'title' => 'Server Rules',
            'body' => 'Updated server rules placeholder.',
            'status' => 'active',
            'published_at' => now(),
        ]);

        $missingAgreements = $this->app->make(RequiredAgreementResolver::class)->missingForUser($user);

        $this->assertCount(1, $missingAgreements);
        $this->assertSame('1.1', $missingAgreements[0]->version);
    }

    /**
     * Resolve the seeded Server Rules version used by registration and account gate assertions.
     */
    private function serverRulesVersion(): AgreementVersion
    {
        /** @var Agreement $serverRules */
        $serverRules = Agreement::query()->where('key', AgreementKey::SERVER_RULES)->firstOrFail();

        /** @var AgreementVersion $serverRulesVersion */
        $serverRulesVersion = $serverRules->versions()->where('version', '1.0')->firstOrFail();

        return $serverRulesVersion;
    }

    /**
     * Create a verified public user who can reach authenticated account routes.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            'status' => PublicUserStatus::Active,
            ...$overrides,
        ]);
    }
}
