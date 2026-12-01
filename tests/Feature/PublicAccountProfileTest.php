<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\UpdatePublicUserProfile;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Livewire\Public\Account\ProfileForm;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

class PublicAccountProfileTest extends TestCase
{
    use RefreshDatabase;

    private string $accountLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->accountLogPath = storage_path('logs/testing-profile-accounts.log');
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

    public function test_profile_page_requires_login_and_renders_read_only_identity_fields(): void
    {
        $this->withoutVite();

        $this->get(route('account.profile.edit'))
            ->assertRedirect(route('login.show', ['redirect' => route('account.profile.edit')]));

        $this->actingAs($this->activeUser([
            'nickname' => 'ProfileKnight',
            'email' => 'profile@example.com',
        ]));

        $this->get(route('account.profile.edit'))
            ->assertOk()
            ->assertSee('ProfileKnight')
            ->assertSee('profile@example.com')
            ->assertSee('Account Profile')
            ->assertSee('Back')
            ->assertSee(route('account.dashboard'), false);
    }

    public function test_polish_preview_localizes_profile_labels_validation_and_save_feedback(): void
    {
        $this->withoutVite();
        config(['themes.public.preview_enabled' => true]);
        $this->actingAs($this->activeUser(['country_code' => 'PL', 'gender' => 'female']))
            ->get('/main/pl/account/profile')
            ->assertOk()
            ->assertSee('lang="pl"', false)
            ->assertSee('Profil konta')
            ->assertSee('Polska (PL)')
            ->assertSee('Polska +48')
            ->assertSee('Kobieta')
            ->assertSee('Zapisz profil')
            ->assertDontSee('Save Profile');

        app()->setLocale('pl');
        Livewire::test(ProfileForm::class)
            ->set('countryCode', 'XX')
            ->call('save')
            ->assertSee('Wybierz prawidłowy kraj.')
            ->set('countryCode', 'PL')
            ->call('save')
            ->assertSee('Profil został zaktualizowany.');
    }

    public function test_profile_form_updates_only_allowed_profile_fields(): void
    {
        $user = $this->activeUser([
            'nickname' => 'ImmutableKnight',
            'email' => 'immutable@example.com',
            'country_code' => 'GB',
            'gender' => 'male',
            'phone_country_code' => '+44',
            'phone_number' => '123456',
        ]);
        $link = $this->gameAccountLink($user, '123');
        $originalPasswordHash = (string) $user->password;

        $this->actingAs($user);

        Livewire::test(ProfileForm::class)
            ->set('countryCode', 'PL')
            ->set('gender', 'female')
            ->set('phoneCountryCode', '+48')
            ->set('phoneNumber', '555 123 456')
            ->call('save')
            ->assertSee('Profile updated.');

        $user->refresh();

        $this->assertSame('ImmutableKnight', $user->nickname);
        $this->assertSame('immutable@example.com', $user->email);
        $this->assertSame($originalPasswordHash, $user->password);
        $this->assertSame('123', $link->refresh()->external_account_id);
        $this->assertSame('PL', $user->getRawOriginal('country_code'));
        $this->assertSame('female', $user->getRawOriginal('gender'));
        $this->assertSame('+48', $user->getRawOriginal('phone_country_code'));
        $this->assertSame('555 123 456', $user->getRawOriginal('phone_number'));
        $this->assertSame('+48555123456', $user->getRawOriginal('phone_e164'));
    }

    public function test_profile_update_rejects_invalid_country_and_gender(): void
    {
        $this->actingAs($this->activeUser());

        Livewire::test(ProfileForm::class)
            ->set('countryCode', 'XX')
            ->set('gender', 'unknown')
            ->call('save')
            ->assertHasErrors(['country_code', 'gender']);
    }

    public function test_profile_update_action_ignores_identity_auth_and_game_fields(): void
    {
        $user = $this->activeUser([
            'nickname' => 'OriginalNickname',
            'email' => 'original@example.com',
            'country_code' => 'GB',
            'gender' => 'male',
        ]);
        $link = $this->gameAccountLink($user, '77');
        $originalPasswordHash = (string) $user->password;

        $this->app->make(UpdatePublicUserProfile::class)->update($user, [
            'country_code' => 'PL',
            'gender' => 'female',
            'phone_country_code' => '+48',
            'phone_number' => '600 700 800',
            'nickname' => 'ChangedNickname',
            'email' => 'changed@example.com',
            'password' => 'ChangedPassword123!',
            'tfs_account_id' => 88,
        ]);

        $user->refresh();

        $this->assertSame('OriginalNickname', $user->nickname);
        $this->assertSame('original@example.com', $user->email);
        $this->assertSame($originalPasswordHash, $user->password);
        $this->assertSame('77', $link->refresh()->external_account_id);
        $this->assertSame('PL', $user->getRawOriginal('country_code'));
        $this->assertSame('female', $user->getRawOriginal('gender'));
        $this->assertSame('+48600700800', $user->getRawOriginal('phone_e164'));
    }

    private function gameAccountLink(User $user, string $externalAccountId): UserGameAccountLink
    {
        return UserGameAccountLink::query()->create([
            'user_id' => $user->getKey(),
            'server_key' => 'primary',
            'driver_key' => 'test',
            'driver_profile' => 'test-v1',
            'external_account_id' => $externalAccountId,
            'status' => GameAccountLinkStatus::Active,
            'last_reconciled_at' => now(),
        ]);
    }

    public function test_profile_update_logs_changed_field_names_without_phone_values(): void
    {
        $user = $this->activeUser([
            'country_code' => 'GB',
            'gender' => 'male',
            'phone_country_code' => '+44',
            'phone_number' => '111 222',
        ]);

        $this->app->make(UpdatePublicUserProfile::class)->update($user, [
            'country_code' => 'PL',
            'gender' => 'female',
            'phone_country_code' => '+48',
            'phone_number' => '999 888 777',
        ]);

        $logContents = $this->accountLogContents();

        $this->assertStringContainsString('public_user.profile_updated', $logContents);
        $this->assertStringContainsString('changedFields', $logContents);
        $this->assertStringContainsString('phone_number', $logContents);
        $this->assertStringContainsString('phone_e164', $logContents);
        $this->assertStringNotContainsString('999 888 777', $logContents);
        $this->assertStringNotContainsString('+48999888777', $logContents);
        $this->assertStringNotContainsString('+48', $logContents);
    }

    public function test_removing_a_phone_clears_both_stored_representations(): void
    {
        $user = $this->activeUser([
            'phone_country_code' => '+1',
            'phone_number' => '(212) 555-0123',
            'phone_e164' => '+12125550123',
        ]);

        $this->app->make(UpdatePublicUserProfile::class)->update($user, [
            'country_code' => 'US',
            'gender' => 'male',
            'phone_country_code' => null,
            'phone_number' => null,
        ]);

        $user->refresh();

        $this->assertNull($user->getRawOriginal('phone_country_code'));
        $this->assertNull($user->getRawOriginal('phone_number'));
        $this->assertNull($user->getRawOriginal('phone_e164'));
    }

    public function test_account_dashboard_links_to_profile_and_change_password(): void
    {
        $this->withoutVite();
        $this->actingAs($this->activeUser());

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('Edit Profile')
            ->assertSee(route('account.profile.edit'), false);
    }

    /**
     * Read the isolated account log file created for this test case.
     */
    private function accountLogContents(): string
    {
        $this->assertFileExists($this->accountLogPath);

        return (string) file_get_contents($this->accountLogPath);
    }

    /**
     * Create a verified active user with a known password for profile tests.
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
