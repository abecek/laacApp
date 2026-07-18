<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Consent\AgreementKey;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_provisions_the_canonical_application_baseline(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('admin_permissions', ['key' => AdminPermissionKey::AdminAccess->value], 'app');
        $this->assertDatabaseHas('admin_roles', ['key' => AdminRoleKey::SuperAdmin->value], 'app');
        $this->assertDatabaseHas('agreements', ['key' => AgreementKey::SERVER_RULES], 'app');
        $this->assertDatabaseHas('seo_pages', ['key' => 'public.home'], 'app');
    }

    public function test_database_seeder_can_run_repeatedly_without_duplicating_test_user(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1, 'app');
        $this->assertDatabaseHas('users', [
            'nickname' => 'test-user',
            'email' => 'test@example.com',
        ], 'app');
    }

    public function test_database_seeder_skips_test_user_when_nickname_is_already_taken(): void
    {
        User::factory()->create([
            'nickname' => 'test-user',
            'email' => 'different@example.com',
        ]);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1, 'app');
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com'], 'app');
    }

    public function test_database_seeder_skips_test_user_when_email_is_already_taken(): void
    {
        User::factory()->create([
            'nickname' => 'different-user',
            'email' => 'test@example.com',
        ]);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1, 'app');
        $this->assertDatabaseMissing('users', ['nickname' => 'test-user'], 'app');
    }
}
