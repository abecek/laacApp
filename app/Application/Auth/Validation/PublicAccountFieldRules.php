<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

class PublicAccountFieldRules
{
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
     * @return list<string>
     */
    public function phoneCountryCodeRules(): array
    {
        return [
            'nullable',
            'required_with:phone_number',
            'string',
            'max:8',
            'regex:/^\+[1-9][0-9]{0,6}$/',
        ];
    }

    /**
     * Allow simple phone number storage while rejecting markup and unexpected control characters.
     *
     * @return list<string>
     */
    public function phoneNumberRules(): array
    {
        return [
            'nullable',
            'string',
            'max:32',
            'regex:/^[0-9 .()-]+$/',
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
     * Provide the current public phone prefix choices until dialing metadata becomes configurable.
     *
     * @return array<string, string>
     */
    public function phoneCountryCodeOptions(): array
    {
        return [
            '+44' => 'United Kingdom +44',
            '+48' => 'Poland +48',
            '+55' => 'Brazil +55',
        ];
    }
}
