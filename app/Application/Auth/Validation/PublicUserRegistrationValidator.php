<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PublicUserRegistrationValidator
{
    /**
     * Keep public registration validation reusable outside controllers and Livewire components.
     */
    public function __construct(
        private readonly ValidationFactory $validationFactory,
    ) {}

    /**
     * Validate the fields needed to create a pending public user account.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        $validatedInput = $this->validationFactory->make($input, [
            'nickname' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:users,nickname',
            ],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', new Password(8)],
            'country_code' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Z]{2}$/',
                $this->allowedCountryRule(),
            ],
            'gender' => ['required', 'string', $this->allowedGenderRule()],
            'phone_country_code' => [
                'nullable',
                'required_with:phone_number',
                'string',
                'max:8',
                'regex:/^\+[1-9][0-9]{0,6}$/',
            ],
            'phone_number' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 .()-]+$/'],
        ])->validate();

        unset($validatedInput['password_confirmation']);

        return $validatedInput;
    }

    /**
     * Read selectable country codes from config so UI and backend validation share one catalog.
     *
     * @return list<string>
     */
    private function allowedCountryValues(): array
    {
        $configuredCountries = config('countries', []);

        if (! is_array($configuredCountries)) {
            return [];
        }

        /** @var array<string, string> $configuredCountries */
        return array_keys($configuredCountries);
    }

    /**
     * Build a Laravel in-rule from configured country identifiers without adding validation dependencies.
     */
    private function allowedCountryRule(): string
    {
        return 'in:'.implode(',', $this->allowedCountryValues());
    }

    /**
     * Limit stored gender values to stable identifiers until a richer profile model exists.
     *
     * @return list<string>
     */
    private function allowedGenderValues(): array
    {
        return ['female', 'male'];
    }

    /**
     * Build a Laravel in-rule from stable profile identifiers without static rule helpers.
     */
    private function allowedGenderRule(): string
    {
        return 'in:'.implode(',', $this->allowedGenderValues());
    }
}
