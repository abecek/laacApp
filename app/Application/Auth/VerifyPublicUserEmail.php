<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\EmailAlreadyVerifiedException;
use App\Application\Auth\Exceptions\EmailVerificationTokenExpiredException;
use App\Application\Auth\Exceptions\EmailVerificationTokenInvalidException;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Throwable;

class VerifyPublicUserEmail
{
    /**
     * Activate public users through one-time, hashed email verification tokens.
     */
    public function __construct(
        private readonly CreateEmailVerificationToken $createToken,
        private readonly DatabaseManager $databaseManager,
        private readonly AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Verify the raw token from the URL and transition a pending user to active.
     *
     * @throws EmailAlreadyVerifiedException
     * @throws EmailVerificationTokenExpiredException
     * @throws EmailVerificationTokenInvalidException
     * @throws Throwable
     */
    public function verify(User $user, string $rawToken): User
    {
        if ($user->email_verified_at !== null) {
            throw new EmailAlreadyVerifiedException('This email address has already been verified.');
        }

        $token = $this->findToken($user, $rawToken);

        if (new DateTimeImmutable((string) $token->expires_at) < new DateTimeImmutable) {
            throw new EmailVerificationTokenExpiredException('The email verification token has expired.');
        }

        /** @var User $verifiedUser */
        $verifiedUser = $this->databaseManager->connection('app')->transaction(
            function () use ($user, $token): User {
                $token->forceFill(['used_at' => now()])->save();

                $user->forceFill([
                    'status' => PublicUserStatus::Active,
                    'email_verified_at' => now(),
                ])->save();

                return $user->refresh();
            }
        );

        $this->accountLogger->emailVerified($verifiedUser);

        return $verifiedUser;
    }

    /**
     * Validate an activation link for a non-mutating GET confirmation page.
     *
     * @throws EmailAlreadyVerifiedException
     * @throws EmailVerificationTokenExpiredException
     * @throws EmailVerificationTokenInvalidException
     */
    public function ensureCanVerify(User $user, string $rawToken): void
    {
        if ($user->email_verified_at !== null) {
            throw new EmailAlreadyVerifiedException('This email address has already been verified.');
        }

        $token = $this->findToken($user, $rawToken);

        if (new DateTimeImmutable((string) $token->expires_at) < new DateTimeImmutable) {
            throw new EmailVerificationTokenExpiredException('The email verification token has expired.');
        }
    }

    /**
     * Resolve the unused, unrevoked token matching the raw URL token for this user.
     *
     * @throws EmailVerificationTokenInvalidException
     */
    private function findToken(User $user, string $rawToken): UserEmailVerificationToken
    {
        /** @var UserEmailVerificationToken|null $token */
        $token = UserEmailVerificationToken::query()
            ->where('user_id', $user->getKey())
            ->where('token_hash', $this->createToken->hashToken($rawToken))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->first();

        if ($token === null) {
            throw new EmailVerificationTokenInvalidException('The email verification token is invalid.');
        }

        return $token;
    }
}
