<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Data\PublicEmailVerificationResult;
use App\Application\GameAccount\ActivatePendingGameAccountCredentials;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Throwable;

/** Coordinate local email verification before attempting the fail-closed external credential activation. */
final readonly class VerifyEmailAndActivateGameAccount
{
    public function __construct(
        private VerifyPublicUserEmail $verifyEmail,
        private ActivatePendingGameAccountCredentials $gameCredentials,
    ) {}

    /**
     * Verify LAAC first; an unavailable game database then leaves the external credential safely unusable.
     *
     * @throws Throwable
     */
    public function verify(User $user, string $rawToken, string $plainPassword): PublicEmailVerificationResult
    {
        $this->gameCredentials->ensureCurrentPassword($user, $plainPassword);
        $verifiedUser = $this->verifyEmail->verify($user, $rawToken);

        // Mailbox ownership never permits credential activation while the portal account is banned.
        if ($verifiedUser->status === PublicUserStatus::Banned) {
            return new PublicEmailVerificationResult(
                $verifiedUser, gameAccountActivated: false, activationPending: false,
            );
        }

        try {
            $activated = $this->gameCredentials->activate($verifiedUser, $plainPassword);
        } catch (Throwable) {
            return new PublicEmailVerificationResult(
                $verifiedUser,
                gameAccountActivated: false,
                activationPending: $this->gameCredentials->isPending($verifiedUser),
            );
        }

        return new PublicEmailVerificationResult(
            $verifiedUser,
            gameAccountActivated: $activated,
            activationPending: false,
        );
    }
}
