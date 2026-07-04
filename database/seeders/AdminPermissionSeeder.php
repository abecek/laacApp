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
        ];
    }
}
