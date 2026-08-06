<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PasswordTokenExpiredException;
use App\Application\Auth\Exceptions\PasswordTokenInvalidException;
use App\Application\Auth\Notifications\PublicPasswordChangedNotification;
use App\Application\GameAccount\SynchronizeLinkedGameAccountCredentials;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class ConfirmPublicUserPasswordChange
{
    /**
     * Apply confirmed password changes only from POST requests handled outside this action.
     */
    public function __construct(
        private readonly CreatePasswordChangeToken $createToken,
        private readonly DatabaseManager $databaseManager,
        private readonly AccountActivityLogger $accountLogger,
        private readonly RetainCurrentGuardSession $retainCurrentSession,
        private readonly Hasher $hasher,
        private readonly SynchronizeLinkedGameAccountCredentials $gameCredentials,
    ) {}

    /**
     * Check whether a confirmation page may be shown without mutating the password.
     *
     * @throws PasswordTokenExpiredException
     * @throws PasswordTokenInvalidException
     * @throws \DateMalformedStringException
     */
    public function ensureTokenCanBeConfirmed(User $user, string $rawToken): void
    {
        $token = $this->findToken($user, $rawToken);
        $this->ensureNotExpired($token);
    }

    /**
     * Consume the pending password hash and revoke reset tokens that should no longer be usable.
     *
     * @throws PasswordTokenExpiredException
     * @throws PasswordTokenInvalidException
     * @throws \DateMalformedStringException
     * @throws Throwable
     */
    public function confirm(User $user, string $rawToken, string $plainPassword, Request $request): void
    {
        $token = $this->findToken($user, $rawToken);
        $this->ensureNotExpired($token);

        if (! $this->hasher->check($plainPassword, $token->new_password_hash)) {
            throw ValidationException::withMessages([
                'password' => __('Enter the same new password that was submitted when this change was requested.'),
            ]);
        }

        $this->databaseManager->connection('app')->transaction(function () use ($user, $token, $plainPassword): void {
            $gameOperation = $this->gameCredentials->updatePassword($user, $plainPassword);
            $token->forceFill(['used_at' => now()])->save();

            // Bumping the generation revokes every other session explicitly, instead of relying only on the
            // framework's implicit password-hash comparison staying in the middleware stack.
            $user->forceFill([
                'password' => $token->new_password_hash,
                'auth_session_version' => ((int) $user->auth_session_version) + 1,
            ])->save();

            UserPasswordResetToken::query()
                ->where('user_id', $user->getKey())
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->update(['revoked_at' => now()]);

            $this->gameCredentials->complete($gameOperation);
        });

        $user->refresh();

        $this->retainCurrentSession->afterCredentialChange('web', $user, $request);

        $this->accountLogger->passwordChanged($user);
        $user->notify(new PublicPasswordChangedNotification);
    }

    /**
     * Resolve the unused, unrevoked password change token matching the raw URL token.
     *
     * @throws PasswordTokenInvalidException
     */
    private function findToken(User $user, string $rawToken): UserPasswordChangeToken
    {
        /** @var UserPasswordChangeToken|null $token */
        $token = UserPasswordChangeToken::query()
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
     * Keep expired tokens distinct from invalid tokens for user-facing confirmation screens.
     *
     * @throws PasswordTokenExpiredException
     * @throws \DateMalformedStringException
     */
    private function ensureNotExpired(UserPasswordChangeToken $token): void
    {
        if (new DateTimeImmutable((string) $token->expires_at) < new DateTimeImmutable) {
            throw new PasswordTokenExpiredException;
        }
    }
}
