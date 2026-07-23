<?php

declare(strict_types=1);

namespace App\Application\Account\Data;

readonly class RegisterPublicUserData
{
    /**
     * Carry validated public registration input into the account creation action.
     */
    public function __construct(
        public string $nickname,
        public string $email,
        public string $plainPassword,
        public string $countryCode,
        public string $gender,
        public ?string $phoneCountryCode,
        public ?string $phoneNumber,
        public ?string $phoneE164,
    ) {}
}
