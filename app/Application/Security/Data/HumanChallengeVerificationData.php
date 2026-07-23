<?php

declare(strict_types=1);

namespace App\Application\Security\Data;

use App\Domain\Security\HumanChallengePurpose;

final readonly class HumanChallengeVerificationData
{
    public function __construct(
        public string $token,
        public HumanChallengePurpose $purpose,
    ) {}
}
