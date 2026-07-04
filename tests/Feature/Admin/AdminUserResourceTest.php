<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminUsers\Pages\CreateAdminUser;
use App\Filament\Resources\AdminUsers\Pages\ListAdminUsers;
use App\Filament\Resources\AdminUsers\Pages\ViewAdminUser;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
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

    public function test_viewing_admin_user_records_activity_event(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $superAdmin = $this->superAdmin();
        $targetAdmin = AdminUser::factory()->create();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($superAdmin, 'admin');

        Livewire::test(ViewAdminUser::class, ['record' => $targetAdmin->getKey()])
            ->assertOk();

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $superAdmin->getKey(),
            'activity_type' => AdminUserActivityType::AdminUserViewed->value,
            'target_type' => 'admin_user',
            'target_id' => $targetAdmin->getKey(),
        ]);
    }

    public function test_admin_user_list_page_does_not_record_activity_events(): void
    {
        $this->seed(AdminRoleSeeder::class);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->superAdmin(), 'admin');

        Livewire::test(ListAdminUsers::class)
            ->assertOk();

        $this->assertDatabaseCount('admin_user_activity_events', 0);
    }

    public function test_latest_login_activity_ignores_non_login_events(): void
    {
        $adminUser = AdminUser::factory()->create();

        AdminUserActivityEvent::factory()->create([
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::AdminUserUpdated,
            'target_type' => 'admin_user',
            'target_id' => $adminUser->getKey(),
            'created_at' => now()->subMinute(),
        ]);
        $loginEvent = AdminUserActivityEvent::factory()->create([
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'target_type' => 'admin_user',
            'target_id' => $adminUser->getKey(),
            'created_at' => now()->subHour(),
        ]);

        $this->assertTrue($adminUser->latestLoginActivityEvent()->first()?->is($loginEvent));
    }

    public function test_admin_user_view_displays_latest_login_at(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $superAdmin = $this->superAdmin();
        $targetAdmin = AdminUser::factory()->create();

        AdminUserActivityEvent::factory()->create([
            'actor_admin_user_id' => $targetAdmin->getKey(),
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'target_type' => 'admin_user',
            'target_id' => $targetAdmin->getKey(),
            'created_at' => now()->setDate(2026, 7, 4)->setTime(17, 1, 23),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($superAdmin, 'admin');

        Livewire::test(ViewAdminUser::class, ['record' => $targetAdmin->getKey()])
            ->assertOk()
            ->assertSee('2026');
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
