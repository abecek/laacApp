<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Account\RegisterPublicUser;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class RegistrationForm extends Component
{
    public string $nickname = '';

    public string $email = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public string $countryCode = 'GB';

    public string $gender = '';

    public ?string $phoneCountryCode = null;

    public ?string $phoneNumber = null;

    public bool $isRegistered = false;

    /**
     * Render the public registration form with placeholder-only account creation messaging.
     */
    public function render(): View
    {
        return view('livewire.public.auth.registration-form', [
            'countryOptions' => $this->countryOptions(),
            'genderOptions' => $this->genderOptions(),
            'phoneCountryCodeOptions' => $this->phoneCountryCodeOptions(),
        ]);
    }

    /**
     * Submit the form through the application registration action, leaving email activation for later.
     */
    public function register(RegisterPublicUser $registerPublicUser): void
    {
        $registerPublicUser->register([
            'nickname' => $this->nickname,
            'email' => $this->email,
            'password' => $this->password,
            'password_confirmation' => $this->passwordConfirmation,
            'country_code' => $this->countryCode,
            'gender' => $this->gender,
            'phone_country_code' => $this->phoneCountryCode,
            'phone_number' => $this->phoneNumber,
        ]);

        $this->resetForm();
        $this->isRegistered = true;
    }

    /**
     * Reset typed form fields after successful registration without changing the success state.
     */
    private function resetForm(): void
    {
        $this->nickname = '';
        $this->email = '';
        $this->password = '';
        $this->passwordConfirmation = '';
        $this->countryCode = 'GB';
        $this->gender = '';
        $this->phoneCountryCode = null;
        $this->phoneNumber = null;
    }

    /**
     * Provide initial supported country choices until localization/profile settings become configurable.
     *
     * @return array<string, string>
     */
    private function countryOptions(): array
    {
        return [
            'GB' => 'United Kingdom',
            'PL' => 'Poland',
            'BR' => 'Brazil',
        ];
    }

    /**
     * Provide stable gender identifiers accepted by the backend registration validator.
     *
     * @return array<string, string>
     */
    private function genderOptions(): array
    {
        return [
            'female' => 'Female',
            'male' => 'Male',
        ];
    }

    /**
     * Provide common dialing prefixes matching the initial country choices.
     *
     * @return array<string, string>
     */
    private function phoneCountryCodeOptions(): array
    {
        return [
            '+44' => 'United Kingdom +44',
            '+48' => 'Poland +48',
            '+55' => 'Brazil +55',
        ];
    }
}
