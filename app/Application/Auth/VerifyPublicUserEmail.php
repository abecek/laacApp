<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\EmailAlreadyVerifiedException;
use App\Application\Auth\Exceptions\EmailVerificationTokenExpiredException;
use App\Application\Auth\Exceptions\EmailVerificationTokenInvalidException;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;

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
     * Verify the mailbox without clearing a ban; only pending activation changes the account status.
     *
     * @throws EmailAlreadyVerifiedException
     * @throws EmailVerificationTokenExpiredException
     * @throws EmailVerificationTokenInvalidException
     * @throws PDOException|QueryException If verification state cannot be read or committed.
     */
    public function verify(User $user, string $rawToken): User
    {
        /** @var User $verifiedUser */
        $verifiedUser = $this->databaseManager->connection('app')->transaction(
            function () use ($user, $rawToken): User {
                $user = User::query()->lockForUpdate()->find($user->getKey());
                if ($user === null) {
                    throw new EmailVerificationTokenInvalidException('The email verification token is invalid.');
                }
                $token = $this->verificationToken($user, $rawToken);
                $token->forceFill(['used_at' => now()])->save();

                $user->forceFill([
                    'status' => $user->status === PublicUserStatus::PendingEmailVerification
                        ? PublicUserStatus::Active : $user->status,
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
     * @throws QueryException If activation state cannot be read.
     */
    public function ensureCanVerify(User $user, string $rawToken): void
    {
        $this->verificationToken($user, $rawToken);
    }

    /**
     * An activation link must never clear moderation, including an uncertain game-ban operation.
     *
     * @throws EmailAlreadyVerifiedException If email verification already completed.
     * @throws EmailVerificationTokenInvalidException If moderation or the token prevents activation.
     * @throws EmailVerificationTokenExpiredException If the active token expired.
     * @throws QueryException If activation state cannot be read.
     */
    private function verificationToken(User $user, string $rawToken): UserEmailVerificationToken
    {
        if ($user->email_verified_at !== null) {
            throw new EmailAlreadyVerifiedException('This email address has already been verified.');
        }

        if (! in_array($user->status, [
            PublicUserStatus::PendingEmailVerification, PublicUserStatus::Active, PublicUserStatus::Banned,
        ], true)
            || GameAccountBanOperation::query()->where('user_id', $user->id)->where('state', 'pending')->exists()) {
            throw new EmailVerificationTokenInvalidException('The email verification token is invalid.');
        }

        $token = $this->findToken($user, $rawToken);

        if ($token->expires_at->isPast()) {
            throw new EmailVerificationTokenExpiredException('The email verification token has expired.');
        }

        return $token;
    }

    /**
     * Resolve the unused token, locking it when called inside the activation transaction.
     *
     * @throws EmailVerificationTokenInvalidException
     * @throws QueryException If the token cannot be read.
     */
    private function findToken(User $user, string $rawToken): UserEmailVerificationToken
    {
        /** @var UserEmailVerificationToken|null $token */
        $token = UserEmailVerificationToken::query()
            ->where('user_id', $user->getKey())
            ->where('token_hash', $this->createToken->hashToken($rawToken))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->lockForUpdate()
            ->first();

        if ($token === null) {
            throw new EmailVerificationTokenInvalidException('The email verification token is invalid.');
        }

        return $token;
    }
}
