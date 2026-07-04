<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Admin\AdminRoleManagementGuard;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminRoleManagementGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_role_cannot_be_deleted(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $superAdminRole = $this->role(AdminRoleKey::SuperAdmin->value);

        $this->expectException(ValidationException::class);

        app(AdminRoleManagementGuard::class)->assertCanDeleteRole($superAdminRole);
    }

    public function test_super_admin_role_must_keep_all_seeded_permissions(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $superAdminRole = $this->role(AdminRoleKey::SuperAdmin->value);

        $this->expectException(ValidationException::class);

        app(AdminRoleManagementGuard::class)->assertCanSyncPermissions($superAdminRole, []);
    }

    public function test_role_cannot_remove_only_panel_access_from_active_admin(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $role = $this->limitedRoleWithAdminAccess();
        $adminUser->roles()->attach($role);

        $this->expectException(ValidationException::class);

        app(AdminRoleManagementGuard::class)->assertCanSyncPermissions($role, []);
    }

    public function test_role_can_remove_access_when_active_admin_has_another_access_role(): void
    {
        $this->expectNotToPerformAssertions();

        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $role = $this->limitedRoleWithAdminAccess();
        $anotherRole = $this->limitedRoleWithAdminAccess('backup_access');

        $adminUser->roles()->attach([$role->getKey(), $anotherRole->getKey()]);

        app(AdminRoleManagementGuard::class)->assertCanSyncPermissions($role, []);
    }

    private function role(string $key): AdminRole
    {
        return AdminRole::query()
            ->where('key', $key)
            ->firstOrFail();
    }

    private function limitedRoleWithAdminAccess(string $key = 'limited_access'): AdminRole
    {
        $role = AdminRole::query()->create([
            'key' => $key,
            'name' => str($key)->replace('_', ' ')->title()->toString(),
            'description' => 'Test role with admin panel access.',
        ]);

        $role->permissions()->attach(
            AdminPermission::query()
                ->where('key', AdminPermissionKey::AdminAccess->value)
                ->valueOrFail('id'),
        );

        return $role;
    }
}
