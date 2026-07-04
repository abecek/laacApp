<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminUsers\Pages;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\AdminUserManagementGuard;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAdminUser extends EditRecord
{
    protected static string $resource = AdminUserResource::class;

    /**
     * Include editable role IDs in the form state without exposing sensitive admin attributes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        assert($record instanceof AdminUser);

        $data['role_ids'] = $record
            ->roles()
            ->pluck('admin_roles.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        unset(
            $data['password'],
            $data['remember_token'],
            $data['two_factor_secret'],
            $data['two_factor_recovery_codes'],
        );

        return $data;
    }

    /**
     * Update only safe admin metadata and role assignments that the current admin is allowed to change.
     *
     * @param  array<string, mixed>  $data
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof AdminUser);

        $roleIds = $data['role_ids'] ?? null;
        unset($data['role_ids']);

        $fromStatus = $record->getRawOriginal('status');

        app(AdminUserManagementGuard::class)->assertCanChangeStatus($record, (string) $data['status']);

        $record->update([
            'status' => $data['status'],
        ]);

        $changedFields = $record->wasChanged('status') ? ['status'] : [];
        $actor = Filament::auth()->user();

        if ($actor instanceof AdminUser && $changedFields !== []) {
            app(AdminActivityLogger::class)->adminUserUpdated($actor, $record, $changedFields);
            app(RecordAdminUserActivity::class)->recordForAdminUser(
                $actor,
                AdminUserActivityType::AdminUserStatusChanged,
                $record,
                [
                    'from_status' => $fromStatus,
                    'to_status' => $record->getRawOriginal('status'),
                ],
            );
        }

        if (is_array($roleIds) && AdminUserResource::canUpdateRoles()) {
            app(AdminUserManagementGuard::class)->assertCanSyncRoles($record, $roleIds);

            $record->roles()->sync($roleIds);
            $record->refresh();

            if ($actor instanceof AdminUser) {
                $roleKeys = AdminRole::query()
                    ->whereKey($roleIds)
                    ->orderBy('key')
                    ->pluck('key')
                    ->all();

                app(AdminActivityLogger::class)->adminUserRolesUpdated($actor, $record, $roleKeys);
                app(RecordAdminUserActivity::class)->recordForAdminUser(
                    $actor,
                    AdminUserActivityType::AdminUserRolesSynced,
                    $record,
                    [
                        'role_ids' => array_map('intval', $roleIds),
                        'role_keys' => $roleKeys,
                    ],
                );
            }
        }

        return $record;
    }
}
