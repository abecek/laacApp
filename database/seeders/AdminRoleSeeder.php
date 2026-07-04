<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Auth\AdminRoleKey;
use App\Models\Auth\AdminRole;
use Illuminate\Database\Seeder;

class AdminRoleSeeder extends Seeder
{
    /**
     * Create the initial super-admin role; runtime ACL treats it as a full permission bypass.
     */
    public function run(): void
    {
        $this->call(AdminPermissionSeeder::class);

        AdminRole::query()->updateOrCreate(
            ['key' => AdminRoleKey::SuperAdmin->value],
            [
                'name' => 'Super admin',
                'description' => 'Full administrative access to every current and future admin permission.',
            ],
        );
    }
}
