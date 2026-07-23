<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Data\PublicUserProfileUpdateData;
use App\Application\Account\Validation\PublicUserProfileUpdateValidator;
use App\Application\Auth\PublicPhoneNumberNormalizer;
use App\Models\User;

class UpdatePublicUserProfile
{
    /**
     * Update only public profile metadata and keep identity/auth fields out of this use case.
     */
    public function __construct(
        private readonly PublicUserProfileUpdateValidator $validator,
        private readonly AccountActivityLogger $accountLogger,
        private readonly PublicPhoneNumberNormalizer $phoneNormalizer,
    ) {}

    /**
     * Persist a public profile update without touching nickname, email, password, or game DB state.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): User
    {
        $validatedInput = $this->validator->validate($input);
        $phone = $this->phoneNormalizer->normalize(
            $validatedInput['phone_country_code'] ?? null,
            $validatedInput['phone_number'] ?? null,
        );
        $profileData = new PublicUserProfileUpdateData(
            countryCode: $validatedInput['country_code'],
            gender: $validatedInput['gender'],
            phoneCountryCode: $phone === null ? null : $validatedInput['phone_country_code'],
            phoneNumber: $phone?->displayNumber,
            phoneE164: $phone?->e164,
        );

        $updateAttributes = $profileData->toUpdateAttributes();
        $changedFields = $this->changedFields($user, $updateAttributes);

        $user->forceFill($updateAttributes)->save();

        if ($changedFields !== []) {
            $this->accountLogger->profileUpdated($user->refresh(), $changedFields);
        }

        return $user->refresh();
    }

    /**
     * Report only changed column names so logs never include phone numbers or other profile values.
     *
     * @param  array<string, string|null>  $updateAttributes
     * @return list<string>
     */
    private function changedFields(User $user, array $updateAttributes): array
    {
        $changedFields = [];

        foreach ($updateAttributes as $fieldName => $fieldValue) {
            if ($user->getAttribute($fieldName) !== $fieldValue) {
                $changedFields[] = $fieldName;
            }
        }

        return $changedFields;
    }
}
