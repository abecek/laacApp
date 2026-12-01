<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Config\Repository;
use libphonenumber\PhoneNumberUtil;
use Locale;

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
    public function prefixOptions(?string $locale = null): array
    {
        $countriesByPrefix = [];

        foreach ($this->countryOptions($locale) as $countryCode => $countryName) {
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
            $options[$prefix] = $this->prefixLabel($prefix, $countries, $locale);
        }

        return $options;
    }

    /**
     * Keep configured ISO codes and use localized territory labels for display.
     *
     * @return array<string, string>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function countryOptions(?string $locale = null): array
    {
        $countries = $this->config->get('countries', []);

        if (! is_array($countries)) {
            return [];
        }

        /** @var array<string, string> $countries */
        if ($locale === null || $locale === 'en') {
            return $countries;
        }

        $language = (string) $this->config->get("public-localization.definitions.{$locale}.html_language", $locale);
        foreach ($countries as $code => $name) {
            $countries[$code] = Locale::getDisplayRegion('und_'.$code, $language) ?: $name;
        }

        return $countries;
    }

    /**
     * @param  array<string, string>  $countries
     */
    private function prefixLabel(string $prefix, array $countries, ?string $locale): string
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

        return trans_choice(':country + :count shared regions :prefix', $additionalRegions, [
            'country' => $mainCountry,
            'prefix' => $prefix,
        ], $locale ?? 'en');
    }
}
