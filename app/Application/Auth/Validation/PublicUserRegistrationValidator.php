<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

use App\Application\Auth\PublicNicknameNormalizer;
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
        private readonly PublicAccountFieldRules $fieldRules,
        private readonly PublicNicknameNormalizer $nicknameNormalizer,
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
        if (is_string($input['nickname'] ?? null)) {
            $input['nickname'] = $this->nicknameNormalizer->normalize($input['nickname']);
        }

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
            'country_code' => $this->fieldRules->countryRules(),
            'gender' => $this->fieldRules->genderRules(),
            'phone_country_code' => $this->fieldRules->phoneCountryCodeRules(),
            'phone_number' => $this->fieldRules->phoneNumberRules(
                is_string($input['phone_country_code'] ?? null) ? $input['phone_country_code'] : null,
            ),
            'viewed_agreement_versions' => ['array'],
            'viewed_agreement_versions.*' => ['integer'],
            'accepted_agreement_versions' => ['array'],
            'accepted_agreement_versions.*' => ['integer'],
        ])->validate();

        unset($validatedInput['password_confirmation']);

        $validatedInput['viewed_agreement_versions'] ??= [];
        $validatedInput['accepted_agreement_versions'] ??= [];

        return $validatedInput;
    }
}
