<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use PDOException;
use PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException;
use PragmaRX\Google2FA\Exceptions\InvalidCharactersException;
use PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ConfirmPublicUserCredentials
{
    public function __construct(
        private Hasher $hasher,
        private PublicTwoFactorAuthenticator $twoFactor,
    ) {}

    /**
     * Verify current portal credentials for one action and consume the TOTP counter on success.
     * Callers own identity locking, action authorization and rate limiting.
     *
     * @throws ValidationException If the password or required one-time code is invalid.
     * @throws RuntimeException If the password hash uses an unsupported algorithm.
     * @throws QueryException|PDOException If replay protection cannot be persisted.
     * @throws DecryptException If the stored authenticator secret cannot be decrypted.
     * @throws InvalidCharactersException If the stored authenticator secret contains invalid characters.
     * @throws SecretKeyTooShortException If the stored authenticator secret is too short.
     * @throws IncompatibleWithGoogleAuthenticatorException If the authenticator secret is incompatible.
     * @throws Throwable If hashing, MFA or model/transaction extensions propagate another error.
     */
    public function assertCurrent(
        User $user,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
    ): void {
        if (! $this->hasher->check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
        if ($user->hasPublicTwoFactorAuthentication() && ! $this->twoFactor->verifyCode($user, $code)) {
            throw ValidationException::withMessages(['code' => __('Enter a valid, unused two-factor code.')]);
        }
    }
}
