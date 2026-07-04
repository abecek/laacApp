<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use Filament\Facades\Filament;

class AdminPermissionChecker
{
    /**
     * Check whether the current Filament admin can use a permission-protected admin feature.
     */
    public function currentCan(AdminPermissionKey|string $permission): bool
    {
        return $this->can($this->currentAdminUser(), $permission);
    }

    /**
     * Check an active admin user against the custom admin ACL.
     */
    public function can(?AdminUser $adminUser, AdminPermissionKey|string $permission): bool
    {
        if (! $adminUser instanceof AdminUser) {
            return false;
        }

        if ($adminUser->getRawOriginal('status') !== AdminUserStatus::Active->value) {
            return false;
        }

        $permissionKey = $permission instanceof AdminPermissionKey ? $permission->value : $permission;

        return $adminUser->hasAdminPermission($permissionKey);
    }

    /**
     * Return the current Filament admin identity without falling back to the public guard.
     */
    public function currentAdminUser(): ?AdminUser
    {
        $adminUser = Filament::auth()->user();

        return $adminUser instanceof AdminUser ? $adminUser : null;
    }
}
