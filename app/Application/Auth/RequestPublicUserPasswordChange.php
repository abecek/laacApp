<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\CurrentPasswordInvalidException;
use App\Application\Auth\Notifications\PublicPasswordChangeConfirmNotification;
use App\Application\GameAccount\SynchronizeLinkedGameAccountCredentials;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Throwable;

class RequestPublicUserPasswordChange
{
    /**
     * Validate current credentials and email a confirmation link before changing the stored password.
     */
    public function __construct(
        private readonly CreatePasswordChangeToken $createToken,
        private readonly Hasher $hasher,
        private readonly AccountActivityLogger $accountLogger,
        private readonly SynchronizeLinkedGameAccountCredentials $gameCredentials,
    ) {}

    /**
     * Store a pending password hash behind a one-time token and notify the current user.
     *
     * @throws CurrentPasswordInvalidException
     * @throws Throwable
     */
    public function request(User $user, string $currentPassword, string $newPassword): void
    {
        if (! $this->hasher->check($currentPassword, (string) $user->password)) {
            throw new CurrentPasswordInvalidException;
        }

        $this->gameCredentials->ensurePasswordCanBeUpdated($user);

        $createdToken = $this->createToken->create($user, $this->hasher->make($newPassword));

        $user->notify(new PublicPasswordChangeConfirmNotification(
            $createdToken->rawToken,
            $createdToken->expiresAt,
        ));

        $this->accountLogger->passwordChangeRequested($user);
    }
}
