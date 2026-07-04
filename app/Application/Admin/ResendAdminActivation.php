<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Admin\Notifications\AdminUserActivationNotification;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivationToken;
use Illuminate\Validation\ValidationException;
use Throwable;

class ResendAdminActivation
{
    /**
     * Reissue admin activation links for pending admin identities.
     */
    public function __construct(
        private readonly CreateAdminActivationToken $activationTokens,
        private readonly AdminActivityLogger $adminLogger,
        private readonly RecordAdminUserActivity $adminUserActivity,
    ) {}

    /**
     * Revoke previous active tokens, issue a new token for the planned role, and send it.
     *
     * @throws Throwable
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function resend(AdminUser $adminUser, AdminUser $actor): void
    {
        if ($adminUser->getRawOriginal('status') !== AdminUserStatus::PendingActivation->value) {
            throw ValidationException::withMessages([
                'admin_user' => 'Only pending admin accounts can receive activation links.',
            ]);
        }

        $role = $this->latestPlannedRole($adminUser);
        $createdToken = $this->activationTokens->create($adminUser, $role);

        $adminUser->notify(new AdminUserActivationNotification($createdToken->rawToken, $createdToken->expiresAt));
        $this->adminLogger->adminActivationEmailResent($actor, $adminUser, $role);
        $this->adminUserActivity->recordForAdminUser(
            $actor,
            AdminUserActivityType::AdminUserActivationResent,
            $adminUser,
            [
                'role_key' => $role->key,
                'role_keys' => [$role->key],
            ],
        );
    }

    /**
     * Resolve the role from the latest activation token, including expired or revoked tokens.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function latestPlannedRole(AdminUser $adminUser): AdminRole
    {
        /** @var AdminUserActivationToken|null $token */
        $token = AdminUserActivationToken::query()
            ->where('admin_user_id', $adminUser->getKey())
            ->latest('id')
            ->first();

        if ($token === null) {
            throw ValidationException::withMessages([
                'admin_user' => 'This pending admin account does not have a planned activation role.',
            ]);
        }

        return $token->adminRole()->firstOrFail();
    }
}
