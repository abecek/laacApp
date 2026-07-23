<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Config\Repository;
use libphonenumber\PhoneNumberUtil;

final readonly class PublicPhoneCatalog
{
    public function __construct(
        private Repository $config,
        private PhoneNumberUtil $phoneNumberUtil,
    ) {}

    public function prefixForCountry(string $countryCode): ?string
    {
        $callingCode = $this->phoneNumberUtil->getCountryCodeForRegion(strtoupper(trim($countryCode)));

        return $callingCode > 0 ? "+{$callingCode}" : null;
    }

    /**
     * Build one selectable option per calling code from all configured countries.
     *
     * @return array<string, string>
     */
    public function prefixOptions(): array
    {
        $countriesByPrefix = [];

        foreach ($this->countryOptions() as $countryCode => $countryName) {
            $prefix = $this->prefixForCountry($countryCode);

            if ($prefix !== null) {
                $countriesByPrefix[$prefix][$countryCode] = $countryName;
            }
        }

        uksort(
            $countriesByPrefix,
            static fn (string $left, string $right): int => (int) substr($left, 1) <=> (int) substr($right, 1),
        );

        $options = [];

        foreach ($countriesByPrefix as $prefix => $countries) {
            $options[$prefix] = $this->prefixLabel($prefix, $countries);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function countryOptions(): array
    {
        $countries = $this->config->get('countries', []);

        if (! is_array($countries)) {
            return [];
        }

        /** @var array<string, string> $countries */
        return $countries;
    }

    /**
     * @param  array<string, string>  $countries
     */
    private function prefixLabel(string $prefix, array $countries): string
    {
        $callingCode = (int) substr($prefix, 1);
        $mainRegion = $this->phoneNumberUtil->getRegionCodeForCountryCode($callingCode);
        $mainCountry = $countries[$mainRegion] ?? reset($countries);
        $additionalRegions = max(0, count($countries) - 1);

        if (! is_string($mainCountry)) {
            return $prefix;
        }

        if ($additionalRegions === 0) {
            return "{$mainCountry} {$prefix}";
        }

        return "{$mainCountry} + {$additionalRegions} shared regions {$prefix}";
    }
}
