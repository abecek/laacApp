<?php

declare(strict_types=1);

namespace Tests\Feature;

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

class PublicRegistrationPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_renders_public_theme_registration_form(): void
    {
        $this->withoutVite();
        $this->seed(AgreementSeeder::class);

        $response = $this->get(route('register.show'));

        $response->assertOk();
        $response->assertSee('Create Account');
        $response->assertSee('Nickname');
        $response->assertDontSee('CAPTCHA Placeholder');
        $response->assertDontSee('challenges.cloudflare.com');
        $response->assertSee('I accept Server Rules');
        $response->assertSee('Server Rules');
        $response->assertSee('Read Server Rules');
        $response->assertSee('did not receive the confirmation email');
        $response->assertSee(route('verification.resend.show'), false);
        $response->assertSee('Already have an active account');
        $response->assertSee(route('login.show'), false);
        $response->assertSee('United States');
        $response->assertSee('Japan');
    }

    public function test_authenticated_user_is_redirected_away_from_register_page(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'status' => PublicUserStatus::Active,
        ]);

        $this->actingAs($user)
            ->get(route('register.show'))
            ->assertRedirect(route('home'));
    }

    public function test_right_sidebar_links_to_public_registration_page(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(route('register.show'), false);
        $response->assertSee('Register account');
    }

    public function test_registration_form_creates_pending_public_user(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'LivewireKnight')
            ->set('email', 'livewire-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('phoneCountryCode', '+48')
            ->set('phoneNumber', '123456789')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertSee('Account created.')
            ->assertDispatched('public-registration-created');

        /** @var User $user */
        $user = User::query()->where('email', 'livewire-knight@example.com')->firstOrFail();

        $this->assertSame('LivewireKnight', $user->nickname);
        $this->assertSame(PublicUserStatus::PendingEmailVerification->value, $user->getRawOriginal('status'));
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->gameAccountLinks()->doesntExist());
        $this->assertSame('PL', $user->getRawOriginal('country_code'));
        $this->assertSame('male', $user->getRawOriginal('gender'));
        $this->assertTrue(Hash::check('CorrectHorseBatteryStaple123!', $user->password));
    }

    public function test_registration_persists_the_canonical_nickname(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', '  lowerKnight  ')
            ->set('email', 'canonical-nickname@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'canonical-nickname@example.com',
            'nickname' => 'LowerKnight',
        ]);
    }

    public function test_registration_form_accepts_searchable_country_selection(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'SearchCountryKnight')
            ->set('email', 'search-country-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countrySearch', 'United')
            ->assertSee('United States')
            ->call('selectCountry', 'US')
            ->set('gender', 'male')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'search-country-knight@example.com')->firstOrFail();

        $this->assertSame('US', $user->getRawOriginal('country_code'));
    }

    public function test_country_selection_suggests_phone_prefix_without_preventing_manual_override(): void
    {
        Livewire::test(RegistrationForm::class)
            ->assertSet('countryCode', 'GB')
            ->assertSet('phoneCountryCode', '+44')
            ->call('selectCountry', 'PL')
            ->assertSet('phoneCountryCode', '+48')
            ->set('phoneCountryCode', '+49')
            ->assertSet('countryCode', 'PL')
            ->assertSet('phoneCountryCode', '+49')
            ->call('selectCountry', 'BR')
            ->assertSet('phoneCountryCode', '+55');
    }

    public function test_registration_can_store_phone_prefix_independent_from_profile_country(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'GermanPhoneKnight')
            ->set('email', 'german-phone-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->call('selectCountry', 'PL')
            ->set('gender', 'male')
            ->set('phoneCountryCode', '+49')
            ->set('phoneNumber', '151 23456789')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'german-phone-knight@example.com',
            'country_code' => 'PL',
            'phone_country_code' => '+49',
            'phone_number' => '151 23456789',
            'phone_e164' => '+4915123456789',
        ]);
    }

    public function test_suggested_prefix_is_not_stored_without_a_phone_number(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'NoPhoneKnight')
            ->set('email', 'no-phone-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->call('selectCountry', 'MX')
            ->assertSet('phoneCountryCode', '+52')
            ->set('gender', 'male')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'no-phone-knight@example.com',
            'country_code' => 'MX',
            'phone_country_code' => null,
            'phone_number' => null,
            'phone_e164' => null,
        ]);
    }

    public function test_registration_form_shows_validation_errors_for_duplicate_identity(): void
    {
        User::factory()->create([
            'nickname' => 'TakenKnight',
            'email' => 'taken@example.com',
        ]);

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'TakenKnight')
            ->set('email', 'taken@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->call('register')
            ->assertHasErrors([
                'nickname',
                'email',
            ]);
    }

    public function test_registration_form_shows_validation_error_for_password_confirmation(): void
    {
        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'MismatchKnight')
            ->set('email', 'mismatch@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'DifferentHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->call('register')
            ->assertHasErrors(['password']);

        $this->assertDatabaseMissing('users', [
            'email' => 'mismatch@example.com',
        ]);
    }

    public function test_registration_requires_server_rules_acceptance(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'RulesKnight')
            ->set('email', 'rules@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('viewedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertHasErrors(['accepted_agreement_versions']);

        $this->assertDatabaseMissing('users', [
            'email' => 'rules@example.com',
        ]);
    }

    public function test_registration_requires_server_rules_modal_to_be_opened_before_acceptance(): void
    {
        $this->seed(AgreementSeeder::class);
        $serverRulesVersion = $this->serverRulesVersion();

        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'UnreadRulesKnight')
            ->set('email', 'unread-rules@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('acceptedAgreementIds', [$serverRulesVersion->id])
            ->call('register')
            ->assertHasErrors(['accepted_agreement_versions']);

        $this->assertDatabaseMissing('users', [
            'email' => 'unread-rules@example.com',
        ]);
    }

    /**
     * Resolve the seeded Server Rules version accepted by registration tests.
     */
    private function serverRulesVersion(): AgreementVersion
    {
        /** @var Agreement $serverRules */
        $serverRules = Agreement::query()->where('key', AgreementKey::SERVER_RULES)->firstOrFail();

        /** @var AgreementVersion $serverRulesVersion */
        $serverRulesVersion = $serverRules->versions()->where('version', '1.0')->firstOrFail();

        return $serverRulesVersion;
    }
}
