<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminRoleKey;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_bootstraps_super_admin_in_production_without_confirmation(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->artisan('admin:user:create', [
            '--no-interaction' => true,
            '--nickname' => 'CommandAdmin',
            '--email' => 'command-admin@example.com',
            '--password' => 'CommandPassword123!',
        ])
            ->assertSuccessful();

        $adminUser = AdminUser::query()
            ->where('email', 'command-admin@example.com')
            ->firstOrFail();

        $this->assertSame('CommandAdmin', $adminUser->nickname);
        $this->assertTrue(Hash::check('CommandPassword123!', $adminUser->password));
        $this->assertTrue($adminUser->hasAdminRole(AdminRoleKey::SuperAdmin->value));
    }

    public function test_command_can_create_admin_with_explicit_role(): void
    {
        $limitedRole = AdminRole::query()->create([
            'key' => 'limited_admin',
            'name' => 'Limited admin',
            'description' => 'Limited test role.',
        ]);

        $this->artisan('admin:user:create', [
            '--nickname' => 'DisabledCommandAdmin',
            '--email' => 'disabled-command-admin@example.com',
            '--password' => 'CommandPassword123!',
            '--status' => 'disabled',
            '--role' => 'limited_admin',
        ])
            ->assertSuccessful();

        $adminUser = AdminUser::query()
            ->where('email', 'disabled-command-admin@example.com')
            ->firstOrFail();

        $this->assertSame('disabled', $adminUser->getRawOriginal('status'));
        $this->assertFalse($adminUser->isSuperAdmin());
        $this->assertTrue($adminUser->roles()->whereKey($limitedRole->getKey())->exists());
    }

    public function test_command_rejects_missing_explicit_role_without_creating_admin(): void
    {
        $this->artisan('admin:user:create', [
            '--nickname' => 'MissingRoleAdmin',
            '--email' => 'missing-role-admin@example.com',
            '--password' => 'CommandPassword123!',
            '--role' => 'missing_role',
        ])
            ->expectsOutputToContain('Admin role [missing_role] does not exist.')
            ->assertFailed();

        $this->assertDatabaseMissing('admin_users', [
            'email' => 'missing-role-admin@example.com',
        ]);
    }

    public function test_command_rejects_duplicate_admin_identity_without_printing_password(): void
    {
        AdminUser::factory()->create([
            'nickname' => 'ExistingCommandAdmin',
            'email' => 'existing-command-admin@example.com',
        ]);

        $this->artisan('admin:user:create', [
            '--nickname' => 'ExistingCommandAdmin',
            '--email' => 'existing-command-admin@example.com',
            '--password' => 'SecretPassword123!',
        ])
            ->expectsOutputToContain('Admin user could not be created.')
            ->doesntExpectOutputToContain('SecretPassword123!')
            ->assertFailed();

        $this->assertDatabaseCount('admin_users', 1);
    }
}
