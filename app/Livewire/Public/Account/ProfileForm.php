<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Account\UpdatePublicUserProfile;
use App\Application\Auth\Validation\PublicAccountFieldRules;
use App\Livewire\Public\Concerns\HandlesSearchableCountries;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class ProfileForm extends Component
{
    use HandlesSearchableCountries;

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
            'phoneCountryCodeOptions' => $this->fieldRules->phoneCountryCodeOptions(app()->getLocale()),
            'selectedCountryCode' => $this->countryCode,
            'selectedCountryLabel' => $this->countryOptionLabel($this->countryCode),
        ]);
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
        return $this->fieldRules->countryOptions(app()->getLocale());
    }

    /**
     * Suggest a prefix only for profiles that do not already contain a phone number.
     */
    protected function afterCountrySelected(string $countryCode): void
    {
        if ($this->phoneNumber === null || trim($this->phoneNumber) === '') {
            $this->phoneCountryCode = $this->fieldRules->phoneCountryCodeForCountry($countryCode);
        }
    }
}
