<?php

declare(strict_types=1);

namespace App\Livewire\Public\Auth;

use App\Application\Account\RegisterPublicUser;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\Validation\PublicAccountFieldRules;
use App\Application\Consent\Data\RequiredAgreementData;
use App\Application\Consent\RequiredAgreementResolver;
use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Consent\AgreementKey;
use App\Domain\Security\HumanChallengePurpose;
use App\Livewire\Concerns\HandlesHumanChallenge;
use App\Livewire\Public\Concerns\HandlesSearchableCountries;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * @SuppressWarnings("PHPMD.TooManyFields")
 */
final class RegistrationForm extends Component
{
    use HandlesHumanChallenge;
    use HandlesSearchableCountries;

    public string $nickname = '';

    public string $email = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public string $countryCode = 'GB';

    public string $countrySearch = '';

    public string $gender = '';

    public ?string $phoneCountryCode = null;

    public ?string $phoneNumber = null;

    /**
     * @var list<int>
     */
    public array $viewedAgreementIds = [];

    /**
     * @var list<int>
     */
    public array $acceptedAgreementIds = [];

    public ?int $openAgreementId = null;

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
        $this->phoneCountryCode = $this->fieldRules->phoneCountryCodeForCountry($this->countryCode);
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
            'requiredAgreements' => $this->agreementResolver->currentRequiredVersions(),
            'optionalAgreements' => $this->agreementResolver->currentOptionalVersions(),
            'openAgreement' => $this->openAgreement(),
        ]);
    }

    /**
     * Mark an agreement version as viewed and open its modal content.
     */
    public function openAgreementModal(int $agreementVersionId): void
    {
        if (! in_array($agreementVersionId, $this->viewedAgreementIds, true)) {
            $this->viewedAgreementIds[] = $agreementVersionId;
        }

        $this->openAgreementId = $agreementVersionId;
    }

    /**
     * Close the currently opened agreement modal.
     */
    public function closeAgreementModal(): void
    {
        $this->openAgreementId = null;
    }

    /**
     * Submit the form through the application registration action, leaving email activation for later.
     */
    public function register(
        RegisterPublicUser $registerPublicUser,
        PublicAuthRateLimiter $rateLimiter,
        VerifyHumanChallenge $challengeVerifier,
    ): void {
        $this->rateLimitMessage = null;

        try {
            $rateLimiter->hitRegistration(request()->ip());
        } catch (PublicAuthRateLimitExceededException $exception) {
            $this->rateLimitMessage = $exception->getMessage();

            return;
        }

        $this->verifyHumanChallenge($challengeVerifier, HumanChallengePurpose::Registration);

        $registerPublicUser->register([
            'nickname' => $this->nickname,
            'email' => $this->email,
            'password' => $this->password,
            'password_confirmation' => $this->passwordConfirmation,
            'country_code' => $this->countryCode,
            'gender' => $this->gender,
            'phone_country_code' => $this->phoneCountryCode,
            'phone_number' => $this->phoneNumber,
            'viewed_agreement_versions' => $this->viewedAgreementIds,
            'accepted_agreement_versions' => $this->acceptedAgreementIds,
        ]);

        $this->resetForm();
        $this->isRegistered = true;
        $this->dispatch('public-registration-created');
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
        $this->phoneCountryCode = $this->fieldRules->phoneCountryCodeForCountry($this->countryCode);
        $this->phoneNumber = null;
        $this->viewedAgreementIds = [];
        $this->acceptedAgreementIds = [];
        $this->openAgreementId = null;
    }

    /**
     * Resolve the currently opened agreement from server-side current agreement data.
     */
    private function openAgreement(): ?RequiredAgreementData
    {
        if ($this->openAgreementId === null) {
            return null;
        }

        $currentAgreements = [
            ...$this->agreementResolver->currentRequiredVersions(),
            ...$this->agreementResolver->currentOptionalVersions(),
        ];

        foreach ($currentAgreements as $agreement) {
            if ($agreement->agreementVersionId === $this->openAgreementId) {
                return $agreement;
            }
        }

        return null;
    }

    /**
     * Provide initial supported country choices until localization/profile settings become configurable.
     *
     * @return array<string, string>
     */
    private function countryOptions(): array
    {
        return $this->fieldRules->countryOptions(app()->getLocale());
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
        return $this->fieldRules->phoneCountryCodeOptions(app()->getLocale());
    }

    /**
     * Suggest the selected country's prefix while keeping the prefix field editable afterwards.
     */
    protected function afterCountrySelected(string $countryCode): void
    {
        $this->phoneCountryCode = $this->fieldRules->phoneCountryCodeForCountry($countryCode);
    }
}
