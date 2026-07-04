<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Account\RegisterPublicUser;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\Validation\PublicAccountFieldRules;
use App\Application\Consent\RequiredAgreementResolver;
use App\Domain\Consent\AgreementKey;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class RegistrationForm extends Component
{
    public string $nickname = '';

    public string $email = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public string $countryCode = 'GB';

    public string $countrySearch = '';

    public string $gender = '';

    public ?string $phoneCountryCode = null;

    public ?string $phoneNumber = null;

    public bool $acceptedServerRules = false;

    public bool $isRegistered = false;

    public ?string $rateLimitMessage = null;

    private PublicAccountFieldRules $fieldRules;

    private RequiredAgreementResolver $agreementResolver;

    /**
     * Resolve shared public account field options without serializing services into Livewire state.
     */
    public function boot(PublicAccountFieldRules $fieldRules, RequiredAgreementResolver $agreementResolver): void
    {
        $this->fieldRules = $fieldRules;
        $this->agreementResolver = $agreementResolver;
    }

    /**
     * Show the default country as the initial visible value in the searchable input.
     */
    public function mount(): void
    {
        $this->restoreCountrySearch();
    }

    /**
     * Render the public registration form with placeholder-only account creation messaging.
     */
    public function render(): View
    {
        return view('livewire.public.auth.registration-form', [
            'countryOptions' => $this->countryOptions(),
            'filteredCountryOptions' => $this->filteredCountryOptions(),
            'genderOptions' => $this->genderOptions(),
            'phoneCountryCodeOptions' => $this->phoneCountryCodeOptions(),
            'selectedCountryCode' => $this->countryCode,
            'selectedCountryLabel' => $this->countryOptionLabel($this->countryCode),
            'serverRulesAgreement' => $this->agreementResolver->currentVersionForKey(AgreementKey::SERVER_RULES),
        ]);
    }

    /**
     * Select a country from the searchable list while keeping the input available for a new search.
     */
    public function selectCountry(string $countryCode): void
    {
        if (! isset($this->countryOptions()[$countryCode])) {
            return;
        }

        $this->countryCode = $countryCode;
        $this->restoreCountrySearch();
    }

    /**
     * Turn the selected country into a placeholder so the input is ready for a new search.
     */
    public function prepareCountrySearch(): void
    {
        $this->countrySearch = '';
    }

    /**
     * Restore the selected country label when the user leaves the field without choosing a new value.
     */
    public function restoreCountrySearch(): void
    {
        $this->countrySearch = $this->countryOptionLabel($this->countryCode);
    }

    /**
     * Submit the form through the application registration action, leaving email activation for later.
     */
    public function register(RegisterPublicUser $registerPublicUser, PublicAuthRateLimiter $rateLimiter): void
    {
        $this->rateLimitMessage = null;

        try {
            $rateLimiter->hitRegistration(request()->ip());
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->rateLimitMessage = $exception->getMessage();

            return;
        }

        $registerPublicUser->register([
            'nickname' => $this->nickname,
            'email' => $this->email,
            'password' => $this->password,
            'password_confirmation' => $this->passwordConfirmation,
            'country_code' => $this->countryCode,
            'gender' => $this->gender,
            'phone_country_code' => $this->phoneCountryCode,
            'phone_number' => $this->phoneNumber,
            'accepted_server_rules' => $this->acceptedServerRules,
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
        $this->restoreCountrySearch();
        $this->gender = '';
        $this->phoneCountryCode = null;
        $this->phoneNumber = null;
        $this->acceptedServerRules = false;
    }

    /**
     * Provide initial supported country choices until localization/profile settings become configurable.
     *
     * @return array<string, string>
     */
    private function countryOptions(): array
    {
        return $this->fieldRules->countryOptions();
    }

    /**
     * Build the searchable country label while keeping the persisted value as an ISO code.
     */
    private function countryOptionLabel(string $countryCode): string
    {
        $countryOptions = $this->countryOptions();

        if (! isset($countryOptions[$countryCode])) {
            return '';
        }

        return sprintf('%s (%s)', $countryOptions[$countryCode], $countryCode);
    }

    /**
     * Filter countries by name or code while showing all countries when no search has been typed.
     *
     * @return array<string, string>
     */
    private function filteredCountryOptions(): array
    {
        $normalizedSearch = strtolower(trim($this->countrySearch));
        $countryOptions = $this->countryOptions();

        if ($normalizedSearch === '' || $this->countrySearch === $this->countryOptionLabel($this->countryCode)) {
            return $countryOptions;
        }

        $filteredCountries = [];

        foreach ($countryOptions as $countryCode => $countryName) {
            if (
                str_contains(strtolower($countryCode), $normalizedSearch)
                || str_contains(strtolower($countryName), $normalizedSearch)
            ) {
                $filteredCountries[$countryCode] = $countryName;
            }
        }

        return $filteredCountries;
    }

    /**
     * Provide stable gender identifiers accepted by the backend registration validator.
     *
     * @return array<string, string>
     */
    private function genderOptions(): array
    {
        return $this->fieldRules->genderOptions();
    }

    /**
     * Provide common dialing prefixes matching the initial country choices.
     *
     * @return array<string, string>
     */
    private function phoneCountryCodeOptions(): array
    {
        return $this->fieldRules->phoneCountryCodeOptions();
    }
}
