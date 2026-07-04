<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Notifications\PublicUserEmailVerificationNotification;
use App\Models\User;
use Throwable;

class SendPublicUserEmailVerification
{
    /**
     * Create a verification token and deliver it through Laravel notifications.
     */
    public function __construct(
        private readonly CreateEmailVerificationToken $createToken,
        private readonly AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Send a public user's activation link without queueing in the current milestone.
     *
     * @throws Throwable
     */
    public function send(User $user): void
    {
        $createdToken = $this->createToken->create($user);

        $user->notify(new PublicUserEmailVerificationNotification(
            $createdToken->rawToken,
            $createdToken->expiresAt,
        ));

        $this->accountLogger->emailVerificationSent($user);
    }
}
