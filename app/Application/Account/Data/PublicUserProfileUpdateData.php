<?php

declare(strict_types=1);

namespace App\Application\Account\Data;

final readonly class PublicUserProfileUpdateData
{
    /**
     * Carry only fields that the public profile update use case is allowed to mutate.
     */
    public function __construct(
        public string $countryCode,
        public string $gender,
        public ?string $phoneCountryCode,
        public ?string $phoneNumber,
        public ?string $phoneE164,
    ) {}

    /**
     * Convert validated profile input into explicitly allowed database columns.
     *
     * @return array<string, string|null>
     */
    public function toUpdateAttributes(): array
    {
        return [
            'country_code' => $this->countryCode,
            'gender' => $this->gender,
            'phone_country_code' => $this->phoneCountryCode,
            'phone_number' => $this->phoneNumber,
            'phone_e164' => $this->phoneE164,
        ];
    }
}
