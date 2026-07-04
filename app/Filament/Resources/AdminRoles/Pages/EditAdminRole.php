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
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAdminRole extends EditRecord
{
    protected static string $resource = AdminRoleResource::class;

    /**
     * Include permission IDs in form state for editable non-system roles.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        assert($record instanceof AdminRole);

        $data['permission_ids'] = $record
            ->permissions()
            ->pluck('admin_permissions.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return $data;
    }

    /**
     * Update role metadata and guarded permission assignments.
     *
     * @param  array<string, mixed>  $data
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof AdminRole);

        $permissionIds = $data['permission_ids'] ?? null;
        unset($data['permission_ids'], $data['key']);

        app(AdminRoleManagementGuard::class)->assertCanUpdateRole($record);

        $record->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        $this->logUpdatedRole($record);

        if (is_array($permissionIds) && AdminRoleResource::canUpdatePermissions($record)) {
            app(AdminRoleManagementGuard::class)->assertCanSyncPermissions($record, $permissionIds);

            $record->permissions()->sync($permissionIds);
            $record->refresh();
            $this->logPermissionAssignments($record, $permissionIds);
        }

        return $record;
    }

    /**
     * @return array<DeleteAction>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (): bool => AdminRoleResource::canDelete($this->getRecord()))
                ->before(
                    fn (AdminRole $record) => app(AdminRoleManagementGuard::class)->assertCanDeleteRole($record),
                )
                ->after(fn (AdminRole $record) => $this->logDeletedRole($record)),
        ];
    }

    /**
     * Record changed safe metadata fields.
     */
    private function logUpdatedRole(AdminRole $role): void
    {
        $actor = Filament::auth()->user();
        $changedFields = array_values(array_intersect(['name', 'description'], array_keys($role->getChanges())));

        if (! $actor instanceof AdminUser || $changedFields === []) {
            return;
        }

        app(AdminActivityLogger::class)->adminRoleUpdated($actor, $role, $changedFields);
        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::RoleUpdated,
            'admin_role',
            $role->getKey(),
            ['changed_fields' => $changedFields],
        );
    }

    /**
     * Record updated permission assignments by key.
     *
     * @param  array<mixed>  $permissionIds
     */
    private function logPermissionAssignments(AdminRole $role, array $permissionIds): void
    {
        $actor = Filament::auth()->user();

        if (! $actor instanceof AdminUser) {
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

    /**
     * Record role deletion after the guarded delete action succeeds.
     */
    private function logDeletedRole(AdminRole $role): void
    {
        $actor = Filament::auth()->user();

        if (! $actor instanceof AdminUser) {
            return;
        }

        app(AdminActivityLogger::class)->adminRoleDeleted($actor, $role);
        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::RoleDeleted,
            'admin_role',
            $role->getKey(),
            ['role_key' => $role->key],
        );
    }
}
