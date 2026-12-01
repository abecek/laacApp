<?php

declare(strict_types=1);

namespace App\Application\Account\Validation;

use App\Application\Auth\Validation\PublicAccountFieldRules;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\ValidationException;

class PublicUserProfileUpdateValidator
{
    /**
     * Keep profile validation outside Livewire while sharing account field rules with registration.
     */
    public function __construct(
        private readonly ValidationFactory $validationFactory,
        private readonly PublicAccountFieldRules $fieldRules,
    ) {}

    /**
     * Validate only mutable profile fields and ignore identity/auth fields supplied by hostile clients.
     *
     * @param  array<string, mixed>  $input
     * @return array{country_code: string, gender: string, phone_country_code?: string|null, phone_number?: string|null}
     *
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        return $this->validationFactory->make($input, [
            'country_code' => $this->fieldRules->countryRules(),
            'gender' => $this->fieldRules->genderRules(),
            'phone_country_code' => $this->fieldRules->phoneCountryCodeRules(),
            'phone_number' => $this->fieldRules->phoneNumberRules(
                is_string($input['phone_country_code'] ?? null) ? $input['phone_country_code'] : null,
            ),
        ], [
            'country_code.*' => __('Choose a valid country.'),
            'gender.*' => __('Choose a valid gender.'),
            'phone_country_code.required_with' => __('Choose a phone prefix for the entered number.'),
            'phone_country_code.*' => __('Choose a valid phone prefix.'),
            'phone_number.regex' => __('Use digits and standard phone number punctuation.'),
            'phone_number.max' => __('The phone number may not exceed 32 characters.'),
        ])->validate();
    }
}
