<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Auth\PublicUserStatus;
use App\Livewire\Public\Auth\RegistrationForm;
use App\Models\User;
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

        $response = $this->get(route('register.show'));

        $response->assertOk();
        $response->assertSee('Create Account');
        $response->assertSee('Nickname');
        $response->assertSee('CAPTCHA will be connected');
        $response->assertSee('I agree to the');
        $response->assertSee('Server Rules');
        $response->assertSee(route('server.rules'), false);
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
        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'LivewireKnight')
            ->set('email', 'livewire-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('phoneCountryCode', '+48')
            ->set('phoneNumber', '123456789')
            ->set('acceptedServerRules', true)
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'livewire-knight@example.com')->firstOrFail();

        $this->assertSame('LivewireKnight', $user->nickname);
        $this->assertSame(PublicUserStatus::PendingEmailVerification->value, $user->getRawOriginal('status'));
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->getRawOriginal('tfs_account_id'));
        $this->assertSame('PL', $user->getRawOriginal('country_code'));
        $this->assertSame('male', $user->getRawOriginal('gender'));
        $this->assertTrue(Hash::check('CorrectHorseBatteryStaple123!', $user->password));
    }

    public function test_registration_form_accepts_searchable_country_selection(): void
    {
        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'SearchCountryKnight')
            ->set('email', 'search-country-knight@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countrySearch', 'United')
            ->assertSee('United States')
            ->call('selectCountry', 'US')
            ->set('gender', 'male')
            ->set('acceptedServerRules', true)
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'search-country-knight@example.com')->firstOrFail();

        $this->assertSame('US', $user->getRawOriginal('country_code'));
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
            ->set('acceptedServerRules', true)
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
            ->set('acceptedServerRules', true)
            ->call('register')
            ->assertHasErrors(['password']);

        $this->assertDatabaseMissing('users', [
            'email' => 'mismatch@example.com',
        ]);
    }

    public function test_registration_requires_server_rules_acceptance(): void
    {
        Livewire::test(RegistrationForm::class)
            ->set('nickname', 'RulesKnight')
            ->set('email', 'rules@example.com')
            ->set('password', 'CorrectHorseBatteryStaple123!')
            ->set('passwordConfirmation', 'CorrectHorseBatteryStaple123!')
            ->set('countryCode', 'PL')
            ->set('gender', 'male')
            ->set('acceptedServerRules', false)
            ->call('register')
            ->assertHasErrors(['accepted_server_rules']);

        $this->assertDatabaseMissing('users', [
            'email' => 'rules@example.com',
        ]);
    }
}
