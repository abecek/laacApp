<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class CancelPublicUserEmailChange
{
    public function __construct(
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Validate a security link without mutating request state from GET.
     *
     * @throws EmailChangeTokenInvalidException
     */
    public function ensureSecurityToken(UserEmailChangeRequest $changeRequest, string $rawToken): void
    {
        if (! hash_equals($changeRequest->security_token_hash, hash('sha256', $rawToken))) {
            throw new EmailChangeTokenInvalidException;
        }
    }

    /**
     * Cancel a pending request after the current mailbox submits its security link.
     */
    public function cancelWithToken(UserEmailChangeRequest $changeRequest, string $rawToken): void
    {
        $this->ensureSecurityToken($changeRequest, $rawToken);
        $this->cancelPending($changeRequest);
    }

    /**
     * Let the authenticated owner cancel only their own pending request.
     */
    public function cancelForUser(User $user, UserEmailChangeRequest $changeRequest): void
    {
        if ((int) $changeRequest->user_id !== (int) $user->getKey()) {
            abort(404);
        }

        $this->cancelPending($changeRequest);
    }

    private function cancelPending(UserEmailChangeRequest $changeRequest): void
    {
        if ($changeRequest->status !== EmailChangeRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'emailChange' => __('This email change request is no longer pending.'),
            ]);
        }

        if (now()->greaterThanOrEqualTo($changeRequest->expires_at)) {
            $changeRequest->forceFill(['status' => EmailChangeRequestStatus::Expired])->save();

            throw ValidationException::withMessages([
                'emailChange' => __('This email change request has expired.'),
            ]);
        }

        $changeRequest->forceFill([
            'status' => EmailChangeRequestStatus::Cancelled,
            'cancelled_at' => now(),
        ])->save();

        /** @var User $user */
        $user = $changeRequest->user()->firstOrFail();
        $this->accountLogger->emailChangeCancelled($user, $changeRequest);
    }
}
