<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

final readonly class PublicPhoneValidationPolicyData
{
    public function __construct(
        public int $minNationalDigits,
        public int $maxNationalDigits,
        public int $maxTotalDigits,
        public bool $usePlanMetadata,
    ) {}
}
