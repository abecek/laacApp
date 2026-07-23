<?php

declare(strict_types=1);

namespace App\Application\Auth\Data;

final readonly class NormalizedPublicPhoneNumberData
{
    /**
     * Carry both the user-facing phone representation and its canonical technical form.
     */
    public function __construct(
        public string $displayNumber,
        public string $e164,
        public string $nationalDigits,
        public bool $isPossible,
    ) {}
}
