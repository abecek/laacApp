<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Admin\Notifications\AdminUserActivationNotification;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
class InviteAdminUser
{
    /**
     * Create admin invitations that grant real panel access only after email activation.
     */
    public function __construct(
        private readonly CreateAdminUser $createAdminUser,
        private readonly CreateAdminActivationToken $activationTokens,
        private readonly DatabaseManager $databaseManager,
        private readonly AdminActivityLogger $adminLogger,
        private readonly RecordAdminUserActivity $adminUserActivity,
    ) {}

    /**
     * Create a pending admin identity, issue an activation token, and email the invite.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function invite(array $input, string $roleKey, ?AdminUser $actor = null): AdminUser
    {
        $role = $this->resolveLoginRole($roleKey);
        $input['status'] = AdminUserStatus::PendingActivation->value;

        /** @var AdminUser $adminUser */
        $adminUser = $this->databaseManager->connection('app')->transaction(
            fn (): AdminUser => $this->createAdminUser->create($input),
        );

        $createdToken = $this->activationTokens->create($adminUser, $role);
        $adminUser->notify(new AdminUserActivationNotification($createdToken->rawToken, $createdToken->expiresAt));

        if ($actor instanceof AdminUser) {
            $this->adminLogger->adminUserCreated($actor, $adminUser);
            $this->adminLogger->adminActivationEmailSent($actor, $adminUser, $role);
            $this->adminUserActivity->recordForAdminUser(
                $actor,
                AdminUserActivityType::AdminUserCreated,
                $adminUser,
                [
                    'role_key' => $role->key,
                    'role_keys' => [$role->key],
                ],
            );
        }

        return $adminUser;
    }

    /**
     * Resolve a role that can actually grant admin panel access after activation.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function resolveLoginRole(string $roleKey): AdminRole
    {
        /** @var AdminRole|null $role */
        $role = AdminRole::query()
            ->where('key', $roleKey)
            ->first();

        if ($role === null) {
            throw ValidationException::withMessages([
                'role_key' => sprintf('Admin role [%s] does not exist.', $roleKey),
            ]);
        }

        if ($role->key === AdminRoleKey::SuperAdmin->value) {
            return $role;
        }

        $hasAdminAccess = $role->permissions()
            ->where('key', AdminPermissionKey::AdminAccess->value)
            ->exists();

        if ($hasAdminAccess) {
            return $role;
        }

        throw ValidationException::withMessages([
            'role_key' => 'The invited admin role must grant admin panel access.',
        ]);
    }
}
