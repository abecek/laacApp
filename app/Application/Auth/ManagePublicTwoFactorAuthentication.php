<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Auth\Notifications\PublicTwoFactorChangedNotification;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use SensitiveParameter;
use Throwable;

final readonly class ManagePublicTwoFactorAuthentication
{
    public function __construct(
        private DatabaseManager $database,
        private PublicTwoFactorAuthenticator $authenticator,
        private RetainCurrentGuardSession $retainCurrentSession,
        private AccountActivityLogger $accountLogger,
        private RecordAdminUserActivity $adminActivity,
        private AdminActivityLogger $adminLogger,
        private Request $request,
    ) {}

    /**
     * @param User $user
     * @param string $secret
     * @param  list<string>  $recoveryCodes
     * @return void
     * @throws Throwable
     */
    public function enable(
        User $user,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] array $recoveryCodes,
    ): void {
        $this->database->connection('app')->transaction(function () use ($user, $secret, $recoveryCodes): void {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $now = now();

            $lockedUser->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_recovery_codes' => $this->authenticator->hashRecoveryCodes($recoveryCodes),
                'two_factor_last_verified_timestep' => null,
                'two_factor_enabled_at' => $now,
                'two_factor_confirmed_at' => $now,
                'auth_session_version' => ((int) $lockedUser->auth_session_version) + 1,
            ])->save();

            $user->setRawAttributes($lockedUser->getAttributes(), true);
            $user->syncOriginal();
        });

        $this->retainCurrentSession->afterCredentialChange('web', $user, $this->request);
        $this->accountLogger->publicTwoFactorStateChanged($user, 'enabled');
        $this->notify($user, 'enabled');
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->authenticator->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->authenticator->hashRecoveryCodes($codes),
            'auth_session_version' => ((int) $user->auth_session_version) + 1,
        ])->save();

        $this->retainCurrentSession->afterCredentialChange('web', $user, $this->request);
        $this->accountLogger->publicTwoFactorRecoveryCodesRegenerated($user);
        $this->notify($user, 'recovery_codes_regenerated');

        return $codes;
    }

    public function disableSelfService(User $user): void
    {
        $this->clear($user);
        $this->retainCurrentSession->afterCredentialChange('web', $user, $this->request);
        $this->accountLogger->publicTwoFactorStateChanged($user, 'disabled');
        $this->notify($user, 'disabled');
    }

    public function resetByRecoveryKey(User $user): void
    {
        if (! $user->hasPublicTwoFactorAuthentication()) {
            return;
        }

        $this->clear($user);
        $this->accountLogger->publicTwoFactorResetCompleted($user, 'recovery_key');
        $this->notify($user, 'recovery_key_reset');
    }

    public function resetByAdmin(AdminUser $actor, User $user): bool
    {
        if (! $user->hasPublicTwoFactorAuthentication()) {
            return false;
        }

        $this->clear($user);
        $this->adminActivity->recordForPublicUser(
            $actor,
            AdminUserActivityType::PublicUserTwoFactorReset,
            $user,
            ['source' => 'admin_panel'],
        );
        $this->adminLogger->publicUserTwoFactorReset($actor, $user);
        $this->accountLogger->publicTwoFactorResetCompleted($user, 'admin');
        $this->notify($user, 'admin_reset');

        return true;
    }

    public function recordRecoveryCodeUsed(User $user): void
    {
        $this->accountLogger->publicTwoFactorRecoveryCodeUsed($user);
    }

    private function clear(User $user): void
    {
        $this->database->connection('app')->transaction(function () use ($user): void {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $lockedUser->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_verified_timestep' => null,
                'two_factor_enabled_at' => null,
                'two_factor_confirmed_at' => null,
                'auth_session_version' => ((int) $lockedUser->auth_session_version) + 1,
            ])->save();

            $user->setRawAttributes($lockedUser->getAttributes(), true);
            $user->syncOriginal();
        });
    }

    private function notify(User $user, string $event): void
    {
        try {
            $user->notify(new PublicTwoFactorChangedNotification($event));
        } catch (Throwable $exception) {
            $this->accountLogger->publicTwoFactorNotificationFailed($user, $event, $exception);
        }
    }
}
