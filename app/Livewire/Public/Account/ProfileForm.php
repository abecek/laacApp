<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Account\UpdatePublicUserProfile;
use App\Application\Auth\Validation\PublicAccountFieldRules;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class ProfileForm extends Component
{
    public string $countryCode = '';

    public string $countrySearch = '';

    public string $gender = '';

    public ?string $phoneCountryCode = null;

    public ?string $phoneNumber = null;

    public ?string $statusMessage = null;

    private PublicAccountFieldRules $fieldRules;

    /**
     * Resolve shared account field options without serializing services into Livewire state.
     */
    public function boot(PublicAccountFieldRules $fieldRules): void
    {
        $this->fieldRules = $fieldRules;
    }

    /**
     * Hydrate the editable profile fields from the authenticated public user.
     */
    public function mount(): void
    {
        $user = $this->authenticatedUser();

        $this->countryCode = (string) $user->getRawOriginal('country_code');
        $this->gender = (string) $user->getRawOriginal('gender');
        $this->phoneCountryCode = $this->nullableStringAttribute($user, 'phone_country_code');
        $this->phoneNumber = $this->nullableStringAttribute($user, 'phone_number');
        $this->restoreCountrySearch();
    }

    /**
     * Render the profile form with read-only identity fields and mutable profile metadata.
     */
    public function render(): View
    {
        return view('livewire.public.account.profile-form', [
            'user' => $this->authenticatedUser(),
            'countryOptions' => $this->countryOptions(),
            'filteredCountryOptions' => $this->filteredCountryOptions(),
            'genderOptions' => $this->fieldRules->genderOptions(),
            'phoneCountryCodeOptions' => $this->fieldRules->phoneCountryCodeOptions(),
            'selectedCountryCode' => $this->countryCode,
            'selectedCountryLabel' => $this->countryOptionLabel($this->countryCode),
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
     * Persist only mutable profile metadata through the application use case.
     */
    public function save(UpdatePublicUserProfile $updateProfile): void
    {
        $updateProfile->update($this->authenticatedUser(), [
            'country_code' => $this->countryCode,
            'gender' => $this->gender,
            'phone_country_code' => $this->phoneCountryCode,
            'phone_number' => $this->phoneNumber,
        ]);

        $this->restoreCountrySearch();
        $this->statusMessage = 'Profile updated.';
    }

    /**
     * Resolve the authenticated public user expected by the auth-protected profile route.
     */
    private function authenticatedUser(): User
    {
        /** @var User $user */
        $user = request()->user();

        return $user;
    }

    /**
     * Convert nullable Eloquent attributes into Livewire-friendly scalar state.
     */
    private function nullableStringAttribute(User $user, string $attributeName): ?string
    {
        $attributeValue = $user->getRawOriginal($attributeName);

        return $attributeValue === null ? null : (string) $attributeValue;
    }

    /**
     * Read country choices from the same shared source used by registration.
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
}
