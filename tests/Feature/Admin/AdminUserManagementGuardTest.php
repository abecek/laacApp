<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Admin\AdminUserManagementGuard;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminUserManagementGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_active_super_admin_cannot_be_disabled(): void
    {
        $adminUser = $this->superAdmin();

        $this->expectException(ValidationException::class);

        app(AdminUserManagementGuard::class)->assertCanChangeStatus($adminUser, AdminUserStatus::Disabled->value);
    }

    public function test_last_active_super_admin_cannot_lose_super_admin_role(): void
    {
        $adminUser = $this->superAdmin();

        $this->expectException(ValidationException::class);

        app(AdminUserManagementGuard::class)->assertCanSyncRoles($adminUser, []);
    }

    public function test_one_of_multiple_active_super_admins_can_be_disabled(): void
    {
        $this->expectNotToPerformAssertions();

        $adminUser = $this->superAdmin();
        $this->superAdmin();

        app(AdminUserManagementGuard::class)->assertCanChangeStatus($adminUser, AdminUserStatus::Disabled->value);
    }

    private function superAdmin(): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create();
        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $adminUser->roles()->attach($superAdminRole);

        return $adminUser;
    }
}
