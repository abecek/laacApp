<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

use App\Application\Auth\PublicPhoneCatalog;
use App\Application\Auth\PublicPhoneConfiguration;
use App\Application\Auth\PublicPhoneNumberNormalizer;
use Illuminate\Validation\Rules\In;

class PublicAccountFieldRules
{
    public function __construct(
        private readonly PublicPhoneCatalog $phoneCatalog,
        private readonly PublicPhoneConfiguration $phoneConfiguration,
        private readonly PublicPhoneNumberNormalizer $phoneNormalizer,
    ) {}

    /**
     * Build country validation from the shared country catalog used by public account forms.
     *
     * @return list<string>
     */
    public function countryRules(): array
    {
        return [
            'required',
            'string',
            'size:2',
            'regex:/^[A-Z]{2}$/',
            'in:'.implode(',', array_keys($this->countryOptions())),
        ];
    }

    /**
     * Keep public gender validation consistent between registration and profile updates.
     *
     * @return list<string>
     */
    public function genderRules(): array
    {
        return [
            'required',
            'string',
            'in:'.implode(',', array_keys($this->genderOptions())),
        ];
    }

    /**
     * Validate optional phone prefixes without implying that phone numbers are required.
     *
     * @return list<string|\Stringable>
     */
    public function phoneCountryCodeRules(): array
    {
        return [
            'nullable',
            'exclude_without:phone_number',
            'required_with:phone_number',
            'string',
            'max:8',
            'regex:/^\+[1-9][0-9]{0,6}$/',
            new In(array_keys($this->phoneCountryCodeOptions())),
        ];
    }

    /**
     * Allow common formatting while checking global, prefix-specific, and numbering-plan limits.
     *
     * @return list<string|PossiblePublicPhoneNumber>
     */
    public function phoneNumberRules(?string $phoneCountryCode = null): array
    {
        return [
            'nullable',
            'string',
            'max:32',
            'regex:/^[0-9 .()-]+$/',
            new PossiblePublicPhoneNumber(
                $phoneCountryCode,
                $this->phoneConfiguration,
                $this->phoneNormalizer,
            ),
        ];
    }

    /**
     * Read selectable country codes from config so UI and backend validation share one catalog.
     *
     * @return array<string, string>
     */
    public function countryOptions(): array
    {
        $configuredCountries = config('countries', []);

        if (! is_array($configuredCountries)) {
            return [];
        }

        /** @var array<string, string> $configuredCountries */
        return $configuredCountries;
    }

    /**
     * Provide stable gender identifiers accepted by public account validators.
     *
     * @return array<string, string>
     */
    public function genderOptions(): array
    {
        return [
            'female' => 'Female',
            'male' => 'Male',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function phoneCountryCodeOptions(): array
    {
        return $this->phoneCatalog->prefixOptions();
    }

    /**
     * Resolve the suggested phone prefix independently from later manual selection.
     */
    public function phoneCountryCodeForCountry(string $countryCode): ?string
    {
        return $this->phoneCatalog->prefixForCountry($countryCode);
    }
}
