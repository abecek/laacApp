<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_seeder_skips_user_creation_without_explicit_credentials(): void
    {
        config()->set('admin.seed.nickname', null);
        config()->set('admin.seed.email', null);
        config()->set('admin.seed.password', null);

        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseCount('admin_roles', 1);
        $this->assertDatabaseCount('admin_permissions', count(AdminPermissionKey::cases()));
        $this->assertDatabaseCount('admin_users', 0);
    }

    public function test_admin_user_seeder_creates_first_super_admin_idempotently(): void
    {
        config()->set('admin.seed.nickname', 'RootAdmin');
        config()->set('admin.seed.email', 'root-admin@example.com');
        config()->set('admin.seed.password', 'InitialPassword123!');

        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $adminUser = AdminUser::query()
            ->where('email', 'root-admin@example.com')
            ->firstOrFail();
        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $this->assertDatabaseCount('admin_users', 1);
        $this->assertTrue(Hash::check('InitialPassword123!', $adminUser->password));
        $this->assertTrue($adminUser->roles()->whereKey($superAdminRole->getKey())->exists());
    }

    public function test_admin_user_seeder_does_not_reset_existing_admin_password(): void
    {
        config()->set('admin.seed.nickname', 'RootAdmin');
        config()->set('admin.seed.email', 'root-admin@example.com');
        config()->set('admin.seed.password', 'InitialPassword123!');

        $this->seed(AdminUserSeeder::class);

        config()->set('admin.seed.password', 'ChangedPassword123!');

        $this->seed(AdminUserSeeder::class);

        $adminUser = AdminUser::query()
            ->where('email', 'root-admin@example.com')
            ->firstOrFail();

        $this->assertTrue(Hash::check('InitialPassword123!', $adminUser->password));
        $this->assertFalse(Hash::check('ChangedPassword123!', $adminUser->password));
    }
}
