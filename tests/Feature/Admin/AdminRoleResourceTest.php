<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminRoleKey;
use App\Filament\Resources\AdminRoles\Pages\EditAdminRole;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminRoleResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_existing_role_does_not_fail_unique_validation_for_its_own_key(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $role = AdminRole::query()->create([
            'key' => 'content_admin',
            'name' => 'Content Admin',
            'description' => 'Content management role.',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($adminUser, 'admin');

        Livewire::test(EditAdminRole::class, ['record' => $role->getKey()])
            ->fillForm([
                'key' => $role->key,
                'name' => 'Updated Content Admin',
                'description' => 'Updated content management role.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('admin_roles', [
            'id' => $role->getKey(),
            'key' => 'content_admin',
            'name' => 'Updated Content Admin',
            'description' => 'Updated content management role.',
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
