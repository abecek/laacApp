<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Throwable;

class ResendPublicUserEmailVerification
{
    public const string NEUTRAL_MESSAGE = 'If this email belongs to an account waiting for verification, '
        .'a new activation link will be sent.';

    /**
     * Resend verification emails without revealing whether an account exists or what state it is in.
     */
    public function __construct(
        private readonly PublicAuthConfiguration $authConfig,
        private readonly SendPublicUserEmailVerification $sendVerification,
        private readonly AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Attempt a resend while keeping missing, verified, and ineligible accounts indistinguishable.
     *
     * @throws PublicAuthRateLimitExceededException
     * @throws Throwable
     */
    public function resend(string $email): string
    {
        $user = $this->unverifiedUser($email);

        if ($user === null) {
            $this->accountLogger->emailVerificationResendRequested($email, false);

            return self::NEUTRAL_MESSAGE;
        }

        $this->guardAgainstCooldown($user);
        $this->sendVerification->send($user);
        $this->accountLogger->emailVerificationResendRequested($email, true);

        return self::NEUTRAL_MESSAGE;
    }

    /**
     * Find users eligible for email verification resend without exposing other account states.
     */
    private function unverifiedUser(string $email): ?User
    {
        /** @var User|null $user */
        $user = User::query()
            ->where('email', $email)
            // Active users can have an unverified email after recovery-key email change.
            ->whereIn('status', [
                PublicUserStatus::PendingEmailVerification,
                PublicUserStatus::Active,
                PublicUserStatus::Banned,
            ])
            ->whereNull('email_verified_at')
            ->first();

        return $user;
    }

    /**
     * Stop repeated sends for an unverified account with a safe public retry-limit error.
     *
     * @throws PublicAuthRateLimitExceededException
     */
    private function guardAgainstCooldown(User $user): void
    {
        $cooldownSeconds = $this->authConfig->resendCooldownSeconds();

        if ($cooldownSeconds <= 0) {
            return;
        }

        $cooldownIsActive = UserEmailVerificationToken::query()
            ->where('user_id', $user->getKey())
            ->where('created_at', '>', Carbon::now()->subSeconds($cooldownSeconds))
            ->exists();

        if ($cooldownIsActive) {
            throw new PublicAuthRateLimitExceededException($cooldownSeconds);
        }
    }
}
