<?php

declare(strict_types=1);

namespace App\Application\Account\Data;

use App\Models\Auth\UserEmailChangeRequest;
use Illuminate\Support\Carbon;

/**
 * Carry persisted recovery-email-change state needed for notification delivery and compensating cancellation.
 */
final readonly class PersistedRecoveryEmailChangeData
{
    /**
     * @param  list<int>  $supersededRequestIds
     */
    public function __construct(
        public UserEmailChangeRequest $request,
        public string $confirmationToken,
        public string $securityToken,
        public Carbon $expiresAt,
        public Carbon $supersededAt,
        public array $supersededRequestIds,
    ) {}
}
