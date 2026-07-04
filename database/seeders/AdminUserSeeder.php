<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the first super admin only when explicit seed credentials are configured.
     */
    public function run(): void
    {
        $this->call(AdminRoleSeeder::class);

        $nickname = $this->configuredString('admin.seed.nickname');
        $email = $this->configuredString('admin.seed.email');
        $password = $this->configuredString('admin.seed.password');

        if ($nickname === null || $email === null || $password === null) {
            return;
        }

        $adminUser = AdminUser::query()->firstOrCreate(
            ['email' => $email],
            [
                'nickname' => $nickname,
                'email_verified_at' => now(),
                'password' => Hash::make($password),
                'status' => AdminUserStatus::Active,
            ],
        );

        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $adminUser->roles()->syncWithoutDetaching([$superAdminRole->getKey()]);
    }

    /**
     * Read a non-empty string from config so seeders can safely skip missing secrets.
     */
    private function configuredString(string $configKey): ?string
    {
        $configuredValue = config($configKey);

        if (! is_string($configuredValue)) {
            return null;
        }

        $configuredValue = trim($configuredValue);

        return $configuredValue === '' ? null : $configuredValue;
    }
}
