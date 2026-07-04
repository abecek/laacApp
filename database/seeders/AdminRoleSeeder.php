<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Auth\AdminRoleKey;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Illuminate\Database\Seeder;

class AdminRoleSeeder extends Seeder
{
    /**
     * Create the initial super-admin role and attach all known admin permissions.
     */
    public function run(): void
    {
        $this->call(AdminPermissionSeeder::class);

        $superAdminRole = AdminRole::query()->updateOrCreate(
            ['key' => AdminRoleKey::SuperAdmin->value],
            [
                'name' => 'Super admin',
                'description' => 'Full administrative access to every current and future admin permission.',
            ],
        );

        $permissionIds = AdminPermission::query()->pluck('id')->all();
        $superAdminRole->permissions()->syncWithoutDetaching($permissionIds);
    }
}
