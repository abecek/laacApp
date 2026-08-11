<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

use App\Application\Auth\PublicNicknameNormalizer;
use App\Domain\Account\PublicNicknameFormatPolicy;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\GameAccount\GameAccountReconstruction;
use Closure;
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
                'min:'.PublicNicknameFormatPolicy::MINIMUM_LENGTH,
                'max:'.PublicNicknameFormatPolicy::MAXIMUM_LENGTH,
                'regex:'.PublicNicknameFormatPolicy::PATTERN,
                'unique:users,nickname',
                $this->notAwaitingReconstruction('account_name_normalized'),
            ],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'unique:users,email',
                $this->notAwaitingReconstruction('email_normalized'),
            ],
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

    /**
     * Refuse an identity value that a pending game-account reconstruction still owns.
     *
     * Without this, an unrelated visitor could register the nickname or address of a legacy engine
     * account and permanently block its owner from recovering it. The engine-side check inside the
     * driver cannot cover this: it is bypassed entirely when game-account integration is disabled.
     *
     * Terminal records are ignored on purpose. A completed reconstruction is already protected by the
     * `users` uniqueness rules, and a revoked one is an explicit operator decision to stop offering it.
     */
    private function notAwaitingReconstruction(string $normalizedColumn): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($normalizedColumn): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $isReserved = GameAccountReconstruction::query()
                ->where('server_key', (string) config('game-driver.server_key'))
                ->where($normalizedColumn, mb_strtolower(trim($value)))
                ->whereNotIn('status', [
                    GameAccountReconstructionStatus::Completed->value,
                    GameAccountReconstructionStatus::Revoked->value,
                ])
                ->exists();

            if ($isReserved) {
                $fail($attribute === 'email'
                    ? 'This email address belongs to an existing game account. Use its recovery link instead.'
                    : 'This account name belongs to an existing game account. Use its recovery link instead.');
            }
        };
    }
}
