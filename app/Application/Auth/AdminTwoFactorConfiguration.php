<?php

declare(strict_types=1);

namespace App\Application\Auth;

use InvalidArgumentException;

final class AdminTwoFactorConfiguration
{
    /**
     * Report whether authenticator-app MFA is registered for the admin panel.
     */
    public function enabled(): bool
    {
        return (bool) config('admin-two-factor.enabled', true);
    }

    /**
     * Require every admin to enroll when the global admin MFA feature is enabled.
     */
    public function required(): bool
    {
        return $this->enabled() && (bool) config('admin-two-factor.required', true);
    }

    /**
     * Return the installation-specific label shown in authenticator applications.
     */
    public function issuer(): string
    {
        return trim((string) config('admin-two-factor.issuer'));
    }

    /**
     * Return the number of single-use recovery codes issued per administrator.
     */
    public function recoveryCodeCount(): int
    {
        return (int) config('admin-two-factor.recovery_code_count', 10);
    }

    /**
     * Return the accepted TOTP time-step tolerance passed to Filament.
     */
    public function codeWindow(): int
    {
        return (int) config('admin-two-factor.code_window', 1);
    }

    /**
     * Reject unsafe or unusable MFA configuration without exposing any secret material.
     */
    public function ensureIsValid(): void
    {
        if (! $this->enabled()) {
            return;
        }

        if ($this->issuer() === '' || mb_strlen($this->issuer()) > 80) {
            throw new InvalidArgumentException(
                'ADMIN_TWO_FACTOR_ISSUER must contain between 1 and 80 characters.',
            );
        }

        if (! in_array($this->recoveryCodeCount(), range(6, 20), true)) {
            throw new InvalidArgumentException(
                'ADMIN_TWO_FACTOR_RECOVERY_CODE_COUNT must be between 6 and 20.',
            );
        }

        if (! in_array($this->codeWindow(), range(0, 2), true)) {
            throw new InvalidArgumentException(
                'ADMIN_TWO_FACTOR_CODE_WINDOW must be between 0 and 2.',
            );
        }
    }
}
