<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the canonical, idempotent baseline required by every application environment.
     *
     * Keep production-safe reference/setup seeders in this manifest. Demo or scenario
     * seeders remain explicit so the default command never activates sample content.
     */
    public function run(): void
    {
        $this->call([
            // Also provisions AdminRoleSeeder -> AdminPermissionSeeder and creates an admin only with ADMIN_SEED_*.
            AdminUserSeeder::class,
            AgreementSeeder::class,
            SeoPageSeeder::class,
            NavigationMenuSeeder::class,
        ]);

        $this->seedLocalTestUser();
    }

    /**
     * Create the deterministic test identity only locally and skip either unique-key collision.
     */
    private function seedLocalTestUser(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $testUserExists = User::query()
            ->where('nickname', 'test-user')
            ->orWhere('email', 'test@example.com')
            ->exists();

        if ($testUserExists) {
            return;
        }

        User::factory()->create([
            'nickname' => 'test-user',
            'email' => 'test@example.com',
        ]);
    }
}
