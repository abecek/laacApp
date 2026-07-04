<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Illuminate\Validation\ValidationException;

class AdminRoleManagementGuard
{
    /**
     * Prevent edits to system role keys and risky role metadata.
     *
     * @throws ValidationException
     */
    public function assertCanUpdateRole(AdminRole $role): void
    {
        if ($role->key !== AdminRoleKey::SuperAdmin->value) {
            return;
        }

        // The system role can keep its display metadata editable, but its key is not form-editable.
    }

    /**
     * Prevent deletion of system roles and roles that are still required for panel access.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function assertCanDeleteRole(AdminRole $role): void
    {
        if ($role->key === AdminRoleKey::SuperAdmin->value) {
            throw ValidationException::withMessages([
                'role' => 'The super admin role cannot be deleted.',
            ]);
        }

        $this->assertActiveAdminsKeepPanelAccess($role, []);
    }

    /**
     * Prevent permission changes that remove panel access from active admins using the role.
     *
     * @param  array<int|string>  $permissionIds
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function assertCanSyncPermissions(AdminRole $role, array $permissionIds): void
    {
        if ($role->key === AdminRoleKey::SuperAdmin->value) {
            $knownPermissionIds = AdminPermission::query()
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $missingPermissionIds = array_diff($knownPermissionIds, array_map('intval', $permissionIds));

            if ($missingPermissionIds === []) {
                return;
            }

            throw ValidationException::withMessages([
                'permission_ids' => 'The super admin role must keep all known admin permissions.',
            ]);
        }

        $this->assertActiveAdminsKeepPanelAccess($role, $permissionIds);
    }

    /**
     * Return whether changing permissions for a role is allowed by system role rules.
     */
    public function canEditPermissions(AdminRole $role): bool
    {
        return $role->key !== AdminRoleKey::SuperAdmin->value;
    }

    /**
     * Ensure all active admins assigned to the role can still enter the panel after a change.
     *
     * @param  array<int|string>  $newPermissionIds
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function assertActiveAdminsKeepPanelAccess(AdminRole $role, array $newPermissionIds): void
    {
        $accessPermissionId = AdminPermission::query()
            ->where('key', AdminPermissionKey::AdminAccess->value)
            ->value('id');

        if ($accessPermissionId === null) {
            throw ValidationException::withMessages([
                'permission_ids' => 'The admin access permission is not seeded.',
            ]);
        }

        $keepsAccess = in_array(
            (int) $accessPermissionId,
            array_map('intval', $newPermissionIds),
            true,
        );

        $activeAdmins = $role->adminUsers()
            ->where('status', AdminUserStatus::Active->value)
            ->get();

        foreach ($activeAdmins as $adminUser) {
            if ($this->adminKeepsPanelAccessWithoutRole($adminUser, $role)) {
                continue;
            }

            if ($keepsAccess) {
                continue;
            }

            throw ValidationException::withMessages([
                'permission_ids' => 'This change would remove admin panel access from an active admin.',
            ]);
        }
    }

    /**
     * Check whether an admin still has panel access through another role.
     */
    private function adminKeepsPanelAccessWithoutRole(AdminUser $adminUser, AdminRole $role): bool
    {
        return $adminUser->roles()
            ->whereKeyNot($role->getKey())
            ->where(function ($query): void {
                $query
                    ->where('key', AdminRoleKey::SuperAdmin->value)
                    ->orWhereHas(
                        'permissions',
                        fn ($permissionQuery) => $permissionQuery->where(
                            'key',
                            AdminPermissionKey::AdminAccess->value,
                        ),
                    );
            })
            ->exists();
    }
}
