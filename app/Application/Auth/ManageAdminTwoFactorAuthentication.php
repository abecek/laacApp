<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class ManageAdminTwoFactorAuthentication
{
    public function __construct(
        private RetainCurrentGuardSession $retainCurrentSession,
        private RecordAdminUserActivity $activity,
        private AdminActivityLogger $logger,
        private Request $request,
    ) {}

    /**
     * Persist a confirmed TOTP secret or disable the factor while revoking other admin sessions.
     */
    public function saveSecret(AdminUser $adminUser, #[SensitiveParameter] ?string $secret): void
    {
        $wasEnabled = filled($adminUser->getAppAuthenticationSecret());
        $willBeEnabled = filled($secret);

        if ($wasEnabled === $willBeEnabled && $adminUser->getAppAuthenticationSecret() === $secret) {
            return;
        }

        DB::connection($adminUser->getConnectionName())->transaction(function () use (
            $adminUser,
            $secret,
            $willBeEnabled,
        ): void {
            $now = now();

            $adminUser->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_enabled_at' => $willBeEnabled ? $now : null,
                'two_factor_confirmed_at' => $willBeEnabled ? $now : null,
                'two_factor_recovery_codes' => $willBeEnabled
                    ? $adminUser->two_factor_recovery_codes
                    : null,
                'auth_session_version' => ((int) $adminUser->auth_session_version) + 1,
            ])->save();
        });

        $this->retainActingSession($adminUser);

        $activityType = $willBeEnabled
            ? AdminUserActivityType::TwoFactorEnabled
            : AdminUserActivityType::TwoFactorDisabled;

        $this->activity->recordForAdminUser($adminUser, $activityType, $adminUser);
        $this->logger->adminTwoFactorStateChanged($adminUser, $willBeEnabled ? 'enabled' : 'disabled');
    }

    /**
     * Store bcrypt recovery-code hashes and audit regeneration without recording their values.
     *
     * @param  array<string>|null  $codes
     */
    public function saveRecoveryCodes(AdminUser $adminUser, #[SensitiveParameter] ?array $codes): void
    {
        $hadRecoveryCodes = filled($adminUser->two_factor_recovery_codes);

        $adminUser->forceFill([
            'two_factor_recovery_codes' => $codes,
            'auth_session_version' => $hadRecoveryCodes && filled($codes)
                ? ((int) $adminUser->auth_session_version) + 1
                : $adminUser->auth_session_version,
        ])->save();

        if (! $hadRecoveryCodes || blank($codes)) {
            return;
        }

        $this->retainActingSession($adminUser);
        $this->activity->recordForAdminUser(
            $adminUser,
            AdminUserActivityType::TwoFactorRecoveryCodesRegenerated,
            $adminUser,
        );
        $this->logger->adminTwoFactorRecoveryCodesRegenerated($adminUser);
    }

    /**
     * Clear a locked-out administrator's MFA material from the CLI and revoke every active admin session.
     */
    public function emergencyDisable(AdminUser $adminUser): bool
    {
        if (! $adminUser->hasStoredAppAuthenticationMaterial()) {
            return false;
        }

        DB::connection($adminUser->getConnectionName())->transaction(function () use ($adminUser): void {
            $adminUser->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_enabled_at' => null,
                'two_factor_confirmed_at' => null,
                'auth_session_version' => ((int) $adminUser->auth_session_version) + 1,
            ])->save();
        });

        $this->activity->recordForAdminUser(
            null,
            AdminUserActivityType::TwoFactorEmergencyReset,
            $adminUser,
            ['source' => 'cli'],
        );
        $this->logger->adminTwoFactorEmergencyReset($adminUser);

        return true;
    }

    /**
     * Audit successful consumption after Filament has atomically removed the recovery-code hash.
     */
    public function recordRecoveryCodeUsed(AdminUser $adminUser): void
    {
        $this->activity->recordForAdminUser(
            $adminUser,
            AdminUserActivityType::TwoFactorRecoveryCodeUsed,
            $adminUser,
        );
        $this->logger->adminTwoFactorRecoveryCodeUsed($adminUser);
    }

    /**
     * Refresh only the acting admin session after self-service MFA changes.
     */
    private function retainActingSession(AdminUser $adminUser): void
    {
        $this->retainCurrentSession->afterCredentialChange('admin', $adminUser, $this->request);
    }
}
