<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Consent\RequiredAgreementResolver;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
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
            ->set('viewedAgreementIds', [$this->serverRulesVersion()->id])
            ->set('acceptedAgreementIds', [$this->serverRulesVersion()->id])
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

    public function test_optional_agreement_can_be_displayed_without_blocking_registration(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();
        $optionalVersion = $this->createOptionalAgreementVersion();

        Livewire::test(RegistrationForm::class)
            ->assertSee('Optional Agreement')
            ->set('nickname', 'OptionalKnight')
            ->set('email', 'optional-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'optional-knight@example.com')->firstOrFail();

        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $serverRulesVersion->id,
        ]);
        $this->assertDatabaseMissing('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
        ]);
    }

    public function test_optional_agreement_is_saved_when_accepted_without_modal_review(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();
        $optionalVersion = $this->createOptionalAgreementVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'OptionalAcceptedKnight')
            ->set('email', 'optional-accepted-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id, $optionalVersion->id])
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'optional-accepted-knight@example.com')->firstOrFail();

        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
        ]);
        $this->assertDatabaseHas('user_agreement_preferences', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
            'is_accepted' => true,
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
            ->assertSee('Required agreements')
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
                'viewed_agreement_versions' => [$serverRulesVersion->id],
                'accepted_agreement_versions' => [$serverRulesVersion->id],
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
        $newVersion = $serverRules->versions()->create([
            'version' => '1.1',
            'status' => 'active',
            'published_at' => now(),
        ]);
        $newVersion->translations()->create([
            'locale' => 'en',
            'title' => 'Server Rules',
            'body' => '<p>Updated server rules placeholder.</p>',
            'body_format' => 'html',
        ]);

        $missingAgreements = $this->app->make(RequiredAgreementResolver::class)->missingForUser($user);

        $this->assertCount(1, $missingAgreements);
        $this->assertSame('1.1', $missingAgreements[0]->version);
    }

    public function test_user_with_current_accepted_version_can_access_account_dashboard(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUser();
        $serverRulesVersion = $this->serverRulesVersion();

        $user->agreementAcceptances()->create([
            'agreement_id' => $serverRulesVersion->agreement_id,
            'agreement_version_id' => $serverRulesVersion->id,
            'accepted_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('My Account');
    }

    public function test_user_with_old_accepted_version_must_accept_current_version_before_account_access(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUser();
        $oldServerRulesVersion = $this->serverRulesVersion();
        $newServerRulesVersion = $this->createServerRulesVersion('2.0');

        $user->agreementAcceptances()->create([
            'agreement_id' => $oldServerRulesVersion->agreement_id,
            'agreement_version_id' => $oldServerRulesVersion->id,
            'accepted_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('account.dashboard'))
            ->assertRedirect(route('account.agreements.index'));

        $this->post(route('account.agreements.accept'), [
            'viewed_agreement_versions' => [$newServerRulesVersion->id],
            'accepted_agreement_versions' => [$newServerRulesVersion->id],
        ])->assertRedirect(route('account.dashboard'));

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('My Account');
    }

    public function test_account_acceptance_requires_current_version_to_be_viewed_before_acceptance(): void
    {
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUser();
        $serverRulesVersion = $this->serverRulesVersion();

        $this->actingAs($user)
            ->post(route('account.agreements.accept'), [
                'accepted_agreement_versions' => [$serverRulesVersion->id],
            ])
            ->assertSessionHasErrors(['accepted_agreement_versions']);

        $this->assertDatabaseMissing('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $serverRulesVersion->id,
        ]);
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
     * Create a newer Server Rules version that becomes the current required version.
     */
    private function createServerRulesVersion(string $version): AgreementVersion
    {
        /** @var Agreement $serverRules */
        $serverRules = Agreement::query()->where('key', AgreementKey::SERVER_RULES)->firstOrFail();

        /** @var AgreementVersion $serverRulesVersion */
        $serverRulesVersion = $serverRules->versions()->create([
            'version' => $version,
            'status' => 'active',
            'published_at' => now(),
        ]);
        $serverRulesVersion->translations()->create([
            'locale' => 'en',
            'title' => 'Server Rules',
            'body' => '<p>Updated server rules placeholder.</p>',
            'body_format' => 'html',
        ]);

        return $serverRulesVersion;
    }

    /**
     * Create a current optional agreement version for optional consent tests.
     */
    private function createOptionalAgreementVersion(): AgreementVersion
    {
        $optionalAgreement = Agreement::query()->create([
            'key' => 'optional_marketing',
            'requirement' => AgreementRequirement::Optional,
            'status' => AgreementStatus::Active,
            'base_locale' => 'en',
            'sort_order' => 20,
        ]);

        /** @var AgreementVersion $optionalVersion */
        $optionalVersion = $optionalAgreement->versions()->create([
            'version' => '1.0',
            'status' => AgreementStatus::Active,
            'published_at' => now(),
        ]);
        $optionalVersion->translations()->create([
            'locale' => 'en',
            'title' => 'Optional Agreement',
            'body' => '<p>Optional agreement placeholder.</p>',
            'body_format' => 'html',
        ]);

        return $optionalVersion;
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
