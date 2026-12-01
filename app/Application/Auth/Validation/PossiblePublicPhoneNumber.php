<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

use App\Application\Auth\PublicPhoneConfiguration;
use App\Application\Auth\PublicPhoneNumberNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class PossiblePublicPhoneNumber implements ValidationRule
{
    public function __construct(
        private ?string $prefix,
        private PublicPhoneConfiguration $configuration,
        private PublicPhoneNumberNormalizer $phoneNormalizer,
    ) {}

    /**
     * Apply global limits, optional prefix overrides, and lenient numbering-plan metadata.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        unset($attribute);

        if ($value === null || $value === '') {
            return;
        }

        $phone = $this->phoneNormalizer->normalize(
            $this->prefix,
            is_string($value) ? $value : null,
        );
        $prefixDigits = $this->digits($this->prefix);

        if ($phone === null || $phone->nationalDigits === '' || $prefixDigits === null) {
            $this->reject($fail);

            return;
        }

        if (! $this->withinConfiguredLimits($phone->nationalDigits, $prefixDigits)) {
            $this->reject($fail);

            return;
        }

        if (! $this->matchesNumberingPlan($phone->isPossible)) {
            $this->reject($fail);
        }
    }

    private function digits(mixed $value): ?string
    {
        return is_string($value) ? preg_replace('/[^0-9]/', '', $value) : null;
    }

    private function withinConfiguredLimits(string $nationalDigits, string $prefixDigits): bool
    {
        $policy = $this->configuration->policyForPrefix($this->prefix);
        $nationalLength = strlen($nationalDigits);

        return $nationalLength >= $policy->minNationalDigits
            && $nationalLength <= $policy->maxNationalDigits
            && strlen($prefixDigits) + $nationalLength <= $policy->maxTotalDigits;
    }

    private function matchesNumberingPlan(bool $isPossible): bool
    {
        $policy = $this->configuration->policyForPrefix($this->prefix);

        return ! $policy->usePlanMetadata || $isPossible;
    }

    private function reject(Closure $fail): void
    {
        $fail(__('Enter a possible phone number for the selected prefix.'));
    }
}
