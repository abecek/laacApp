<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Consent\UpdateOptionalAgreementPreference;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Consent\AgreementKey;
use App\Livewire\Public\Account\AgreementPreferenceForm;
use App\Models\Consent\Agreement;
use App\Models\Consent\AgreementVersion;
use App\Models\User;
use Database\Seeders\AgreementSeeder;
use Database\Seeders\OptionalAgreementDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PublicAgreementPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private string $accountLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->accountLogPath = storage_path('logs/testing-accounts.log');
        config()->set('logging.channels.accounts.path', $this->accountLogPath);
        Log::forgetChannel('accounts');

        if (file_exists($this->accountLogPath)) {
            unlink($this->accountLogPath);
        }
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('accounts');

        if (file_exists($this->accountLogPath)) {
            unlink($this->accountLogPath);
        }

        parent::tearDown();
    }

    public function test_account_dashboard_links_to_agreement_preferences(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();

        $this->actingAs($user)
            ->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('Agreement Preferences')
            ->assertSee(route('account.agreement-preferences'), false);
    }

    public function test_guest_cannot_access_agreement_preferences(): void
    {
        $this->get(route('account.agreement-preferences'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.agreement-preferences')]));
    }

    public function test_agreement_preferences_render_required_read_only_and_optional_controls(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);
        $this->seed(OptionalAgreementDemoSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();

        $this->actingAs($user)
            ->get(route('account.agreement-preferences'))
            ->assertOk()
            ->assertSee('Required agreements')
            ->assertSee('Server Rules')
            ->assertSee('Status: Accepted')
            ->assertSee('Optional agreements')
            ->assertSee('Community Updates')
            ->assertSee('Enable')
            ->assertDontSee('You must open and review this agreement before accepting it.');
    }

    public function test_polish_preview_localizes_agreement_preferences_and_actions(): void
    {
        $this->withoutVite();
        config(['themes.public.preview_enabled' => true]);
        $this->seed(AgreementSeeder::class);
        $this->seed(OptionalAgreementDemoSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();

        $this->actingAs($user)->get('/harbor/pl/account/agreement-preferences')
            ->assertOk()
            ->assertSee('Preferencje zgód')
            ->assertSee('Wymagane zgody')
            ->assertSee('Zgody opcjonalne')
            ->assertSee('Status: Zaakceptowane')
            ->assertSee('Włącz')
            ->assertDontSee('Required agreements');

        app()->setLocale('pl');
        Livewire::test(AgreementPreferenceForm::class)
            ->call('toggleOptional', $this->agreementVersion(AgreementKey::COMMUNITY_UPDATES)->id)
            ->assertSee('Preferencja zgody została zaktualizowana.')
            ->assertSee('Wyłącz');
    }

    public function test_server_rules_modal_uses_the_shared_themed_scrollbar(): void
    {
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();
        $version = $this->agreementVersion(AgreementKey::SERVER_RULES);

        Livewire::actingAs($user)->test(AgreementPreferenceForm::class)
            ->call('openAgreementModal', $version->id)
            ->assertSee('theme-scrollbar max-h-[60vh] overflow-y-auto p-4', false)
            ->assertSee('Server Rules')
            ->call('closeAgreementModal')->assertSet('openAgreementId', null);
    }

    public function test_user_can_enable_and_disable_optional_agreement_without_deleting_acceptance_history(): void
    {
        $this->seed(AgreementSeeder::class);
        $this->seed(OptionalAgreementDemoSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();
        $optionalVersion = $this->agreementVersion(AgreementKey::COMMUNITY_UPDATES);

        Livewire::actingAs($user)
            ->test(AgreementPreferenceForm::class)
            ->assertSee('Community Updates')
            ->call('toggleOptional', $optionalVersion->id)
            ->assertSee('Agreement preference updated.');

        $this->assertDatabaseHas('user_agreement_preferences', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
            'is_accepted' => true,
        ]);
        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
        ]);

        Livewire::actingAs($user)
            ->test(AgreementPreferenceForm::class)
            ->call('toggleOptional', $optionalVersion->id);

        $this->assertDatabaseHas('user_agreement_preferences', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
            'is_accepted' => false,
        ]);
        $this->assertDatabaseHas('user_agreement_acceptances', [
            'user_id' => $user->id,
            'agreement_version_id' => $optionalVersion->id,
        ]);

        $logContents = (string) file_get_contents($this->accountLogPath);

        $this->assertStringContainsString('public_user.optional_agreement_preference_updated', $logContents);
        $this->assertStringContainsString('"agreementKey":"community_updates"', $logContents);
    }

    public function test_optional_preference_action_rejects_required_agreement_versions(): void
    {
        $this->seed(AgreementSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();
        $requiredVersion = $this->agreementVersion(AgreementKey::SERVER_RULES);

        $this->expectException(ValidationException::class);

        $this->app->make(UpdateOptionalAgreementPreference::class)->update($user, $requiredVersion->id, false);
    }

    public function test_optional_preference_action_rejects_old_optional_versions(): void
    {
        $this->seed(AgreementSeeder::class);
        $this->seed(OptionalAgreementDemoSeeder::class);
        $user = $this->activeUserWithCurrentRequiredAgreements();

        /** @var Agreement $optionalAgreement */
        $optionalAgreement = Agreement::query()->where('key', AgreementKey::COMMUNITY_UPDATES)->firstOrFail();
        /** @var AgreementVersion $oldOptionalVersion */
        $oldOptionalVersion = $optionalAgreement->versions()->create([
            'version' => '0.9',
            'status' => 'active',
            'published_at' => '2025-12-31 00:00:00',
        ]);
        $oldOptionalVersion->translations()->create([
            'locale' => 'en',
            'title' => 'Community Updates',
            'body' => '<p>Old optional agreement text.</p>',
            'body_format' => 'html',
        ]);

        $this->expectException(ValidationException::class);

        $this->app->make(UpdateOptionalAgreementPreference::class)->update($user, $oldOptionalVersion->id, true);
    }

    /**
     * Create a verified active user who already accepted current required agreements.
     */
    private function activeUserWithCurrentRequiredAgreements(): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            'status' => PublicUserStatus::Active,
        ]);
        $serverRulesVersion = $this->agreementVersion(AgreementKey::SERVER_RULES);

        $user->agreementAcceptances()->create([
            'agreement_id' => $serverRulesVersion->agreement_id,
            'agreement_version_id' => $serverRulesVersion->id,
            'accepted_at' => now(),
        ]);

        return $user;
    }

    /**
     * Resolve the current seeded agreement version by logical key.
     */
    private function agreementVersion(string $agreementKey): AgreementVersion
    {
        /** @var Agreement $agreement */
        $agreement = Agreement::query()->where('key', $agreementKey)->firstOrFail();

        /** @var AgreementVersion $agreementVersion */
        $agreementVersion = $agreement->versions()->orderByDesc('published_at')->orderByDesc('id')->firstOrFail();

        return $agreementVersion;
    }
}
