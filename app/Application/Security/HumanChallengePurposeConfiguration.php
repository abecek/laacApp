<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\HumanChallengePurpose;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class HumanChallengePurposeConfiguration
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    public function protects(HumanChallengePurpose $purpose): bool
    {
        return in_array($purpose, $this->protectedPurposes(), true);
    }

    /**
     * @return list<HumanChallengePurpose>
     */
    private function protectedPurposes(): array
    {
        $values = $this->config->get('human-challenge.protected_purposes', []);

        if (! is_array($values)) {
            throw new InvalidArgumentException('Human challenge protected purposes must be an array.');
        }

        $purposes = [];

        foreach ($values as $value) {
            $normalizedValue = trim((string) $value);
            $purpose = HumanChallengePurpose::tryFrom($normalizedValue);

            if ($purpose === null) {
                throw new InvalidArgumentException("Unsupported human challenge purpose [{$normalizedValue}].");
            }

            $purposes[$purpose->value] = $purpose;
        }

        return array_values($purposes);
    }
}
