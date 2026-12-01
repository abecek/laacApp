<?php

declare(strict_types=1);

namespace App\Livewire\Public\Concerns;

trait HandlesSearchableCountries
{
    /**
     * Select a country from the searchable list while keeping the input available for a new search.
     */
    public function selectCountry(string $countryCode): void
    {
        if (! isset($this->countryOptions()[$countryCode])) {
            return;
        }

        $this->countryCode = $countryCode;
        $this->restoreCountrySearch();
        $this->afterCountrySelected($countryCode);
    }

    /**
     * Turn the selected country into a placeholder so the input is ready for a new search.
     */
    public function prepareCountrySearch(): void
    {
        $this->countrySearch = '';
    }

    /**
     * Restore the selected country label when the user leaves the field without choosing a new value.
     */
    public function restoreCountrySearch(): void
    {
        $this->countrySearch = $this->countryOptionLabel($this->countryCode);
    }

    /**
     * Build the searchable country label while keeping the persisted value as an ISO code.
     */
    private function countryOptionLabel(string $countryCode): string
    {
        $countryOptions = $this->countryOptions();

        if (! isset($countryOptions[$countryCode])) {
            return '';
        }

        return sprintf('%s (%s)', $countryOptions[$countryCode], $countryCode);
    }

    /**
     * Filter countries by name or code while showing all countries when no search has been typed.
     *
     * @return array<string, string>
     */
    private function filteredCountryOptions(): array
    {
        $normalizedSearch = mb_strtolower(trim($this->countrySearch));
        $countryOptions = $this->countryOptions();

        if ($normalizedSearch === '' || $this->countrySearch === $this->countryOptionLabel($this->countryCode)) {
            return $countryOptions;
        }

        $filteredCountries = [];

        foreach ($countryOptions as $countryCode => $countryName) {
            if (
                str_contains(strtolower($countryCode), $normalizedSearch)
                || str_contains(mb_strtolower($countryName), $normalizedSearch)
            ) {
                $filteredCountries[$countryCode] = $countryName;
            }
        }

        return $filteredCountries;
    }

    /**
     * Provide country choices from the component-specific source.
     *
     * @return array<string, string>
     */
    abstract private function countryOptions(): array;

    /**
     * Allow each form to decide how country selection affects its other fields.
     */
    abstract protected function afterCountrySelected(string $countryCode): void;
}
