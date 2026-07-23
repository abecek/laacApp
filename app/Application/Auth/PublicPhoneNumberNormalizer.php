<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Data\NormalizedPublicPhoneNumberData;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final readonly class PublicPhoneNumberNormalizer
{
    public function __construct(
        private PhoneNumberUtil $phoneNumberUtil,
    ) {}

    /**
     * Parse a national number using its separately selected calling code.
     */
    public function normalize(?string $prefix, ?string $displayNumber): ?NormalizedPublicPhoneNumberData
    {
        $normalizedPrefix = $this->normalizedPrefix($prefix);
        $normalizedDisplay = is_string($displayNumber) ? trim($displayNumber) : '';

        if ($normalizedPrefix === null || $normalizedDisplay === '') {
            return null;
        }

        $phoneNumber = $this->parse($normalizedPrefix, $normalizedDisplay);

        if ($phoneNumber === null) {
            return null;
        }

        $e164 = $this->phoneNumberUtil->format($phoneNumber, PhoneNumberFormat::E164);
        $nationalDigits = $this->nationalDigits($e164, $normalizedPrefix);

        if ($nationalDigits === null) {
            return null;
        }

        return new NormalizedPublicPhoneNumberData(
            displayNumber: $normalizedDisplay,
            e164: $e164,
            nationalDigits: $nationalDigits,
            isPossible: $this->phoneNumberUtil->isPossibleNumber($phoneNumber),
        );
    }

    /**
     * Accept only a canonical international calling-code prefix.
     */
    private function normalizedPrefix(?string $prefix): ?string
    {
        $normalizedPrefix = is_string($prefix) ? trim($prefix) : '';

        return preg_match('/^\+[1-9][0-9]{0,6}$/', $normalizedPrefix) === 1
            ? $normalizedPrefix
            : null;
    }

    /**
     * Parse the display value in the numbering region represented by the selected prefix.
     */
    private function parse(string $prefix, string $displayNumber): ?PhoneNumber
    {
        $callingCode = (int) substr($prefix, 1);
        $regionCode = $this->phoneNumberUtil->getRegionCodeForCountryCode($callingCode);

        if ($regionCode === 'ZZ' || $regionCode === '001') {
            return null;
        }

        try {
            $phoneNumber = $this->phoneNumberUtil->parse($displayNumber, $regionCode);
        } catch (NumberParseException) {
            return null;
        }

        return $phoneNumber->getCountryCode() === $callingCode ? $phoneNumber : null;
    }

    /**
     * Extract canonical national digits from the full E.164 representation.
     */
    private function nationalDigits(string $e164, string $prefix): ?string
    {
        $e164Digits = preg_replace('/[^0-9]/', '', $e164);
        $prefixDigits = substr($prefix, 1);

        if (! is_string($e164Digits) || ! str_starts_with($e164Digits, $prefixDigits)) {
            return null;
        }

        return substr($e164Digits, strlen($prefixDigits));
    }
}
