<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PasswordTokenExpiredException;
use App\Application\Auth\Exceptions\PasswordTokenInvalidException;
use App\Application\Auth\Notifications\PublicPasswordResetCompletedNotification;
use App\Application\GameAccount\SynchronizeLinkedGameAccountCredentials;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class ResetPublicUserPassword
{
    /**
     * Apply guest password resets only after a valid token and POSTed new password are present.
     */
    public function __construct(
        private readonly CreatePasswordResetToken $createToken,
        private readonly DatabaseManager $databaseManager,
        private readonly Hasher $hasher,
        private readonly AccountActivityLogger $accountLogger,
        private readonly SynchronizeLinkedGameAccountCredentials $gameCredentials,
        private readonly CharacterAccessHolds $holds,
    ) {}

    /**
     * Check whether the reset form may be shown without mutating the password.
     *
     * @throws PasswordTokenExpiredException
     * @throws PasswordTokenInvalidException
     * @throws \DateMalformedStringException
     */
    public function ensureTokenCanBeUsed(User $user, string $rawToken): void
    {
        $token = $this->findToken($user, $rawToken);
        $this->ensureNotExpired($token);
    }

    /**
     * Hash the submitted password, consume the token, and revoke pending change confirmations.
     *
     * @throws PasswordTokenExpiredException
     * @throws PasswordTokenInvalidException
     * @throws \DateMalformedStringException
     * @throws Throwable
     */
    public function reset(User $user, string $rawToken, string $newPassword): void
    {
        $token = $this->findToken($user, $rawToken);
        $this->ensureNotExpired($token);

        $this->databaseManager->connection('app')->transaction(function () use ($user, $token, $newPassword): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($this->holds->getWebRestriction($user) === 'security_report') {
                throw new PasswordTokenInvalidException;
            }
            $gameOperation = $this->gameCredentials->updatePassword($user, $newPassword);
            $token->forceFill(['used_at' => now()])->save();

            $user->forceFill(['password' => $this->hasher->make($newPassword)])->save();

            UserPasswordChangeToken::query()
                ->where('user_id', $user->getKey())
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->update(['revoked_at' => now()]);

            $this->gameCredentials->complete($gameOperation);
        });

        $this->accountLogger->passwordResetCompleted($user->refresh());
        $user->notify(new PublicPasswordResetCompletedNotification);
    }

    /**
     * Resolve the unused, unrevoked reset token matching the raw URL token.
     *
     * @throws PasswordTokenInvalidException
     */
    private function findToken(User $user, string $rawToken): UserPasswordResetToken
    {
        if ($this->holds->getWebRestriction($user) === 'security_report') {
            throw new PasswordTokenInvalidException;
        }

        /** @var UserPasswordResetToken|null $token */
        $token = UserPasswordResetToken::query()
            ->where('user_id', $user->getKey())
            ->where('token_hash', $this->createToken->hashToken($rawToken))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->first();

        if ($token === null) {
            throw new PasswordTokenInvalidException;
        }

        return $token;
    }

    /**
     * Keep expired tokens distinct from invalid tokens for user-facing reset screens.
     *
     * @throws PasswordTokenExpiredException
     * @throws \DateMalformedStringException
     */
    private function ensureNotExpired(UserPasswordResetToken $token): void
    {
        if (new DateTimeImmutable((string) $token->expires_at) < new DateTimeImmutable) {
            throw new PasswordTokenExpiredException;
        }
    }
}
