<?php

declare(strict_types=1);

namespace App\Application\Account\Data;

use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Support\Carbon;

final readonly class GeneratedRecoveryKeyData
{
    public function __construct(
        public User $user,
        public string $recoveryKey,
        public Carbon $generatedAt,
        public ?Carbon $activatesAt = null,
        public ?UserRecoveryKeyChangeRequest $changeRequest = null,
    ) {}
}
