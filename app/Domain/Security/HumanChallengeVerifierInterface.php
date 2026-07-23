<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Application\Security\Data\HumanChallengeVerificationData;

interface HumanChallengeVerifierInterface
{
    /**
     * Verify one provider token against the expected form purpose and deployment hostname.
     */
    public function verify(HumanChallengeVerificationData $data): void;
}
