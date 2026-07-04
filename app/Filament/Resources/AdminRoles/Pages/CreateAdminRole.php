<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminRoles\Pages;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\AdminRoleManagementGuard;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminRoles\AdminRoleResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAdminRole extends CreateRecord
{
    protected static string $resource = AdminRoleResource::class;

    /**
     * Create an admin ACL role and attach its initial code-owned permissions.
     *
     * @param  array<string, mixed>  $data
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function handleRecordCreation(array $data): Model
    {
        $permissionIds = $data['permission_ids'] ?? [];
        unset($data['permission_ids']);

        $role = AdminRole::query()->create($data);

        if (is_array($permissionIds) && AdminRoleResource::canUpdatePermissions()) {
            app(AdminRoleManagementGuard::class)->assertCanSyncPermissions($role, $permissionIds);
            $role->permissions()->sync($permissionIds);
        }

        $this->logCreatedRole($role);
        $this->logPermissionAssignments($role, $permissionIds);

        return $role;
    }

    /**
     * Record role creation if the current panel actor is available.
     */
    private function logCreatedRole(AdminRole $role): void
    {
        $actor = Filament::auth()->user();

        if (! $actor instanceof AdminUser) {
            return;
        }

        app(AdminActivityLogger::class)->adminRoleCreated($actor, $role);
        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::RoleCreated,
            'admin_role',
            $role->getKey(),
            ['role_key' => $role->key],
        );
    }

    /**
     * Record initial permission assignments by key.
     *
     * @param  array<mixed>  $permissionIds
     */
    private function logPermissionAssignments(AdminRole $role, array $permissionIds): void
    {
        $actor = Filament::auth()->user();

        if (! $actor instanceof AdminUser || $permissionIds === []) {
            return;
        }

        $permissionKeys = AdminPermission::query()
            ->whereKey($permissionIds)
            ->orderBy('key')
            ->pluck('key')
            ->all();

        app(AdminActivityLogger::class)->adminRolePermissionsUpdated($actor, $role, $permissionKeys);
        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::RolePermissionsSynced,
            'admin_role',
            $role->getKey(),
            [
                'permission_ids' => array_map('intval', $permissionIds),
                'permission_keys' => $permissionKeys,
            ],
        );
    }
}
