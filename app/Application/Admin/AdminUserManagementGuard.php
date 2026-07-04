<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Illuminate\Validation\ValidationException;

class AdminUserManagementGuard
{
    /**
     * Prevent status changes that would leave the panel without an active super admin.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function assertCanChangeStatus(AdminUser $adminUser, string $newStatus): void
    {
        if ($newStatus === AdminUserStatus::Active->value) {
            return;
        }

        if (! $this->isLastActiveSuperAdmin($adminUser)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => 'The last active super admin cannot be disabled or deleted.',
        ]);
    }

    /**
     * Prevent role changes that would remove the last active super admin from ACL.
     *
     * @param  array<int|string>  $roleIds
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function assertCanSyncRoles(AdminUser $adminUser, array $roleIds): void
    {
        if (! $this->isLastActiveSuperAdmin($adminUser)) {
            return;
        }

        $superAdminRoleId = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->value('id');

        if ($superAdminRoleId !== null && in_array((int) $superAdminRoleId, array_map('intval', $roleIds), true)) {
            return;
        }

        throw ValidationException::withMessages([
            'role_ids' => 'The last active super admin must keep the super admin role.',
        ]);
    }

    /**
     * Determine whether the target currently is the only active super admin.
     */
    public function isLastActiveSuperAdmin(AdminUser $adminUser): bool
    {
        if ($adminUser->getRawOriginal('status') !== AdminUserStatus::Active->value) {
            return false;
        }

        if (! $adminUser->hasAdminRole(AdminRoleKey::SuperAdmin->value)) {
            return false;
        }

        return AdminUser::query()
            ->where('status', AdminUserStatus::Active->value)
            ->whereHas('roles', fn ($query) => $query->where('key', AdminRoleKey::SuperAdmin->value))
            ->whereKeyNot($adminUser->getKey())
            ->doesntExist();
    }
}
