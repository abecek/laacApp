<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAclTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_acl_tables_live_on_the_app_database(): void
    {
        $this->assertSame('app', (new AdminRole)->getConnectionName());
        $this->assertSame('app', (new AdminPermission)->getConnectionName());
    }

    public function test_role_seeder_creates_super_admin_role_with_foundation_permissions(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminAccess->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminDashboardView->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::SystemStatusView->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminUsersView->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminUsersCreate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminUsersUpdate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminUsersRolesUpdate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminRolesView->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminRolesCreate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminRolesUpdate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminRolesDelete->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminRolesPermissionsUpdate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::AdminPermissionsView->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::PublicUsersView->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::PublicUsersModerate->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::PublicUsersStatusSuspend->value,
        ]);
        $this->assertDatabaseHas('admin_permissions', [
            'key' => AdminPermissionKey::PublicUsersRecoveryKeyChangesStop->value,
        ]);
        $this->assertSame(
            'Full administrative access to every current and future admin permission.',
            $superAdminRole->description,
        );
    }

    public function test_acl_helpers_recognize_super_admin_and_role_permissions(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $adminUser->roles()->attach($superAdminRole);

        $this->assertTrue($adminUser->isSuperAdmin());
        $this->assertTrue($adminUser->hasAdminRole(AdminRoleKey::SuperAdmin->value));
        $this->assertTrue($adminUser->hasAdminPermission('future.permission'));
    }

    public function test_admin_without_role_does_not_have_foundation_permissions(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();

        $this->assertFalse($adminUser->isSuperAdmin());
        $this->assertFalse($adminUser->hasAdminPermission(AdminPermissionKey::AdminAccess->value));
    }
}
