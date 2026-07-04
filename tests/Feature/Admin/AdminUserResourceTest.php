<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminRoleKey;
use App\Filament\Resources\AdminUsers\Pages\CreateAdminUser;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUserResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_admin_user_shows_validation_error_for_duplicate_nickname(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $existingAdmin = AdminUser::factory()->create([
            'nickname' => 'existing_admin',
            'email' => 'existing-admin@example.com',
        ]);

        $superAdmin = $this->superAdmin();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($superAdmin, 'admin');

        Livewire::test(CreateAdminUser::class)
            ->fillForm([
                'nickname' => $existingAdmin->nickname,
                'email' => 'new-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
                'password_confirmation' => 'CorrectHorseBatteryStaple123!',
                'role_key' => AdminRoleKey::SuperAdmin->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['nickname']);

        $this->assertDatabaseMissing('admin_users', [
            'email' => 'new-admin@example.com',
        ]);
    }

    private function superAdmin(): AdminUser
    {
        $adminUser = AdminUser::factory()->create();
        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $adminUser->roles()->attach($superAdminRole);

        return $adminUser;
    }
}
