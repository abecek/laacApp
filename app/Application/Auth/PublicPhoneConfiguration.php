<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Data\PublicPhoneValidationPolicyData;
use Illuminate\Contracts\Config\Repository;

final readonly class PublicPhoneConfiguration
{
    public function __construct(
        private Repository $config,
    ) {}

    /**
     * Resolve global validation defaults with optional per-prefix overrides.
     */
    public function policyForPrefix(?string $prefix): PublicPhoneValidationPolicyData
    {
        $globalRules = $this->rulesAt('accounts.phone.global_rules');
        $prefixRules = $this->rulesAt('accounts.phone.prefix_rules');
        $overrides = is_string($prefix) && is_array($prefixRules[$prefix] ?? null)
            ? $prefixRules[$prefix]
            : [];

        $minimumDigits = $this->boundedInteger(
            $overrides['minimum_national_digits'] ?? $globalRules['minimum_national_digits'] ?? 4,
            4,
            1,
            14,
        );
        $maximumDigits = $this->boundedInteger(
            $overrides['maximum_national_digits'] ?? $globalRules['maximum_national_digits'] ?? 14,
            14,
            $minimumDigits,
            14,
        );
        $maximumTotalDigits = $this->boundedInteger(
            $overrides['maximum_total_digits'] ?? $globalRules['maximum_total_digits'] ?? 15,
            15,
            $minimumDigits + 1,
            15,
        );
        $useMetadata = $this->boolean(
            $overrides['use_numbering_plan_metadata']
                ?? $globalRules['use_numbering_plan_metadata']
                ?? true,
            true,
        );

        return new PublicPhoneValidationPolicyData(
            minNationalDigits: $minimumDigits,
            maxNationalDigits: $maximumDigits,
            maxTotalDigits: $maximumTotalDigits,
            usePlanMetadata: $useMetadata,
        );
    }

    /**
     * @return array<mixed>
     */
    private function rulesAt(string $key): array
    {
        $rules = $this->config->get($key, []);

        return is_array($rules) ? $rules : [];
    }

    private function boundedInteger(mixed $value, int $default, int $minimum, int $maximum): int
    {
        $validatedValue = filter_var($value, FILTER_VALIDATE_INT);

        if ($validatedValue === false) {
            return $default;
        }

        return max($minimum, min($maximum, $validatedValue));
    }

    private function boolean(mixed $value, bool $default): bool
    {
        $validatedValue = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return $validatedValue ?? $default;
    }
}
