<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminPermissions\Pages\ViewAdminPermission;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPermissionResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewing_admin_permission_records_activity_event(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $permission = AdminPermission::query()
            ->where('key', AdminPermissionKey::AdminAccess->value)
            ->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewAdminPermission::class, ['record' => $permission->getKey()])
            ->assertOk();

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PermissionViewed->value,
            'target_type' => 'admin_permission',
            'target_id' => $permission->getKey(),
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
