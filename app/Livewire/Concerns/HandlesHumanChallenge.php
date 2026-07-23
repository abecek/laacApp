<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Application\Security\VerifyHumanChallenge;
use App\Domain\Security\HumanChallengePurpose;

trait HandlesHumanChallenge
{
    public string $humanChallengeToken = '';

    protected function verifyHumanChallenge(
        VerifyHumanChallenge $verifier,
        HumanChallengePurpose $purpose,
    ): void {
        try {
            $verifier->verify($this->humanChallengeToken, $purpose);
        } finally {
            $this->humanChallengeToken = '';
            $this->dispatch('human-challenge-reset', purpose: $purpose->value);
        }
    }
}
