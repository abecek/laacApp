<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Auth\AdminPermissionKey;
use App\Models\Auth\AdminPermission;
use Illuminate\Database\Seeder;

class AdminPermissionSeeder extends Seeder
{
    /**
     * Create the initial admin permission keys used by the Filament foundation.
     */
    public function run(): void
    {
        foreach ($this->permissions() as $permission) {
            AdminPermission::query()->updateOrCreate(
                ['key' => $permission['key']],
                [
                    'name' => $permission['name'],
                    'description' => $permission['description'],
                ],
            );
        }
    }

    /**
     * Return stable permission metadata without coupling seeders to Filament classes.
     *
     * @return list<array{key: string, name: string, description: string}>
     */
    private function permissions(): array
    {
        return [
            [
                'key' => AdminPermissionKey::AdminAccess->value,
                'name' => 'Admin panel access',
                'description' => 'Allows an active admin identity to authenticate into the Filament panel.',
            ],
            [
                'key' => AdminPermissionKey::AdminDashboardView->value,
                'name' => 'View admin dashboard',
                'description' => 'Allows an admin to view the base Filament dashboard.',
            ],
            [
                'key' => AdminPermissionKey::SystemStatusView->value,
                'name' => 'View system status',
                'description' => 'Allows an admin to view the technical system status page.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersView->value,
                'name' => 'View admin users',
                'description' => 'Allows an admin to view admin identities and their roles.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersCreate->value,
                'name' => 'Create admin users',
                'description' => 'Allows an admin to create separate admin identities.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersUpdate->value,
                'name' => 'Update admin users',
                'description' => 'Allows an admin to update safe admin identity fields.',
            ],
            [
                'key' => AdminPermissionKey::AdminUsersRolesUpdate->value,
                'name' => 'Update admin user roles',
                'description' => 'Allows an admin to change admin identity role assignments.',
            ],
        ];
    }
}
