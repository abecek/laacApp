<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Application\Auth\ManageAdminTwoFactorAuthentication;
use App\Models\AdminUser;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Illuminate\Support\Facades\Hash;
use LogicException;
use SensitiveParameter;

final class AdminAppAuthentication extends AppAuthentication
{
    /**
     * Route confirmed enrollment and self-service disablement through LAAC session and audit handling.
     */
    public function saveSecret(HasAppAuthentication $user, #[SensitiveParameter] ?string $secret): void
    {
        if (! $user instanceof AdminUser) {
            throw new LogicException('Admin app authentication requires an AdminUser identity.');
        }

        app(ManageAdminTwoFactorAuthentication::class)->saveSecret($user, $secret);
    }

    /**
     * Route recovery-code persistence through LAAC without exposing code hashes to logs.
     *
     * @param  array<string>|null  $codes
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function saveRecoveryCodes(
        HasAppAuthenticationRecovery $user,
        #[SensitiveParameter] ?array $codes,
    ): void {
        if (! $user instanceof AdminUser) {
            throw new LogicException('Admin app authentication recovery requires an AdminUser identity.');
        }

        if (is_array($codes)) {
            $codes = array_map(
                fn (#[SensitiveParameter] string $code): string => Hash::make($code),
                $codes,
            );
        }

        app(ManageAdminTwoFactorAuthentication::class)->saveRecoveryCodes($user, $codes);
    }

    /**
     * Preserve Filament's atomic single-use verification and add a secret-free LAAC audit event.
     */
    public function verifyRecoveryCode(
        #[SensitiveParameter] string $recoveryCode,
        ?HasAppAuthenticationRecovery $user = null,
    ): bool {
        $isValid = parent::verifyRecoveryCode($recoveryCode, $user);

        if ($isValid && $user instanceof AdminUser) {
            app(ManageAdminTwoFactorAuthentication::class)->recordRecoveryCodeUsed($user);
        }

        return $isValid;
    }
}
