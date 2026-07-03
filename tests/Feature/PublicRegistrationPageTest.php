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
            ->call('register')
            ->assertSee('Account created.');

        /** @var User $user */
        $user = User::query()->where('email', 'livewire-knight@example.com')->firstOrFail();

        $this->assertSame('LivewireKnight', $user->nickname);
        $this->assertSame(PublicUserStatus::PendingEmailVerification, $user->status);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->tfs_account_id);
        $this->assertSame('PL', $user->country_code);
        $this->assertSame('male', $user->gender);
        $this->assertTrue(Hash::check('CorrectHorseBatteryStaple123!', $user->password));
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
}
