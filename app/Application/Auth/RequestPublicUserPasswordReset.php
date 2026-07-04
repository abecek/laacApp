<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Notifications\PublicUserPasswordResetNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Throwable;

class RequestPublicUserPasswordReset
{
    public const string NEUTRAL_MESSAGE =
        'If this email belongs to an account eligible for password reset, a reset link will be sent.';

    /**
     * Send guest reset links only to eligible users while preserving account-state privacy.
     */
    public function __construct(
        private readonly CreatePasswordResetToken $createToken,
    ) {}

    /**
     * Accept any email and keep the response neutral for missing or ineligible accounts.
     *
     * @throws Throwable
     */
    public function request(string $email): void
    {
        $user = $this->findEligibleUser($email);

        if ($user === null) {
            return;
        }

        $createdToken = $this->createToken->create($user);

        $user->notify(new PublicUserPasswordResetNotification($createdToken->rawToken, $createdToken->expiresAt));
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

        if ($user->getRawOriginal('status') !== PublicUserStatus::Active->value) {
            return null;
        }

        return $user;
    }
}
