<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Notifications\PublicUserPasswordResetNotification;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Throwable;

class RequestPublicUserPasswordReset
{
    public const string NEUTRAL_MESSAGE =
        'If this email belongs to an account eligible for password reset, a reset link will be sent.';

    public const string ACTIVE_UNVERIFIED_MESSAGE =
        'This email address belongs to an active account, but it is not verified yet. '
        .'Request a new activation link before using password reset.';

    /**
     * Send guest reset links only to eligible users while preserving account-state privacy.
     */
    public function __construct(
        private readonly CreatePasswordResetToken $createToken,
        private readonly AccountActivityLogger $accountLogger,
        private readonly CharacterAccessHolds $holds,
    ) {}

    /**
     * Accept any email and keep the response neutral for missing or ineligible accounts.
     *
     * @throws Throwable
     */
    public function request(string $email): string
    {
        if ($this->isActiveUnverifiedUser($email)) {
            $this->accountLogger->passwordResetRequested($email, null);

            return self::ACTIVE_UNVERIFIED_MESSAGE;
        }

        $user = $this->findEligibleUser($email);

        if ($user === null) {
            $this->accountLogger->passwordResetRequested($email, null);

            return self::NEUTRAL_MESSAGE;
        }

        $createdToken = $this->createToken->create($user);

        $user->notify(new PublicUserPasswordResetNotification($createdToken->rawToken, $createdToken->expiresAt));
        $this->accountLogger->passwordResetRequested($email, $user);

        return self::NEUTRAL_MESSAGE;
    }

    /**
     * Find only active, verified users without exposing why other accounts are skipped.
     */
    private function findEligibleUser(string $email): ?User
    {
        /** @var User|null $user */
        $user = User::query()
            ->where('email', strtolower(trim($email)))
            ->first();

        if ($user === null) {
            return null;
        }

        if ($user->email_verified_at === null) {
            return null;
        }

        if ($user->getRawOriginal('status') !== PublicUserStatus::Active->value
            || $this->holds->getWebRestriction($user) === 'security_report') {
            return null;
        }

        return $user;
    }

    /**
     * Active users can become temporarily unverified after recovery-key email change.
     */
    private function isActiveUnverifiedUser(string $email): bool
    {
        return User::query()
            ->where('email', strtolower(trim($email)))
            ->where('status', PublicUserStatus::Active->value)
            ->whereNull('email_verified_at')
            ->exists();
    }
}
