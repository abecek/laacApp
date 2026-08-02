<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Exceptions\MissingQRCodeServiceException;
use PragmaRX\Google2FAQRCode\Google2FA;
use SensitiveParameter;
use PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException;
use PragmaRX\Google2FA\Exceptions\InvalidCharactersException;
use PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException;

/**
 * @SuppressWarnings("PHPMD.CyclomaticComplexity")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class PublicTwoFactorAuthenticator
{
    public function __construct(
        private Google2FA $google2FA,
        private PublicTwoFactorConfiguration $configuration,
        private DatabaseManager $database,
    ) {}

    /**
     * @return string
     * @throws IncompatibleWithGoogleAuthenticatorException
     * @throws InvalidCharactersException
     * @throws SecretKeyTooShortException
     */
    public function generateSecret(): string
    {
        return $this->google2FA->generateSecretKey(16);
    }

    /**
     * @throws MissingQRCodeServiceException
     */
    public function qrCodeDataUri(#[SensitiveParameter] string $secret, User $user): string
    {
        return $this->google2FA->getQRCodeInline(
            $this->configuration->issuer(),
            (string) $user->email,
            $secret,
        );
    }

    public function verifyEnrollmentCode(#[SensitiveParameter] string $secret, string $code): bool
    {
        return $this->validCodeFormat($code)
            && $this->google2FA->verifyKey($secret, $code, $this->configuration->codeWindow());
    }

    /**
     * Verify and atomically remember the accepted TOTP time step to prevent replay.
     */
    public function verifyCode(User $user, string $code): bool
    {
        if (! $this->validCodeFormat($code)) {
            return false;
        }

        return $this->database->connection('app')->transaction(function () use ($user, $code): bool {
            /** @var User|null $lockedUser */
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (! $lockedUser instanceof User || ! $lockedUser->hasPublicTwoFactorAuthentication()) {
                return false;
            }

            $secret = $lockedUser->getAttribute('two_factor_secret');

            if (! is_string($secret) || $secret === '') {
                return false;
            }

            $timestamp = $this->google2FA->verifyKeyNewer(
                $secret,
                $code,
                $lockedUser->getAttribute('two_factor_last_verified_timestep'),
                $this->configuration->codeWindow(),
            );

            if ($timestamp === false) {
                return false;
            }

            $lockedUser->forceFill([
                'two_factor_last_verified_timestep' => $timestamp === true
                    ? $this->google2FA->getTimestamp()
                    : $timestamp,
            ])->save();

            return true;
        });
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($index = 0; $index < $this->configuration->recoveryCodeCount(); $index++) {
            $codes[] = Str::upper(Str::random(10).'-'.Str::random(10));
        }

        return $codes;
    }

    /**
     * Atomically consume at most one matching recovery code.
     */
    public function verifyRecoveryCode(User $user, #[SensitiveParameter] string $recoveryCode): bool
    {
        $normalizedCode = Str::upper(trim($recoveryCode));

        if ($normalizedCode === '' || mb_strlen($normalizedCode) > 64) {
            return false;
        }

        return $this->database->connection('app')->transaction(function () use ($user, $normalizedCode): bool {
            /** @var User|null $lockedUser */
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (! $lockedUser instanceof User || ! $lockedUser->hasPublicTwoFactorAuthentication()) {
                return false;
            }

            $storedCodes = $lockedUser->getAttribute('two_factor_recovery_codes');

            if (! is_array($storedCodes)) {
                return false;
            }

            $remainingCodes = [];
            $matched = false;

            foreach ($storedCodes as $storedCode) {
                if (! $matched && is_string($storedCode) && Hash::check($normalizedCode, $storedCode)) {
                    $matched = true;

                    continue;
                }

                if (is_string($storedCode)) {
                    $remainingCodes[] = $storedCode;
                }
            }

            if ($matched) {
                $lockedUser->forceFill(['two_factor_recovery_codes' => $remainingCodes])->save();
            }

            return $matched;
        });
    }

    /**
     * @param  list<string>  $recoveryCodes
     * @return list<string>
     */
    public function hashRecoveryCodes(#[SensitiveParameter] array $recoveryCodes): array
    {
        return array_map(
            static fn (#[SensitiveParameter] string $code): string => Hash::make($code),
            $recoveryCodes,
        );
    }

    private function validCodeFormat(string $code): bool
    {
        return preg_match('/^[0-9]{6}$/', trim($code)) === 1;
    }
}
