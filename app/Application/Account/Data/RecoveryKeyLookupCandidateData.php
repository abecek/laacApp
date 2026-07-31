<?php

declare(strict_types=1);

namespace App\Application\Account\Data;

use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;

/**
 * Represent the single active or pending record selected by indexed recovery-key lookup.
 */
final readonly class RecoveryKeyLookupCandidateData
{
    public function __construct(
        public ?User $user = null,
        public ?UserRecoveryKeyChangeRequest $pendingChange = null,
    ) {}
}
