<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Filament\Resources\NavigationItems\NavigationItemResource;
use App\Filament\Resources\NavigationItems\Pages\CreateNavigationItem;
use App\Filament\Resources\NavigationItems\Pages\EditNavigationItem;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationMenu;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\NavigationMenuSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NavigationItemResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AdminRoleSeeder::class, NavigationMenuSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutVite();
    }

    public function test_edit_delete_requires_confirmation_and_removes_cached_link_with_an_audit(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );
        $this->actingAs($admin, 'admin');
        $item = $this->item();
        $this->get(route('home'))->assertSee('Removable navigation link');

        $page = Livewire::test(EditNavigationItem::class, ['record' => $item->getKey()])
            ->assertActionVisible('delete')
            ->mountAction('delete')
            ->assertActionMounted('delete');
        $this->assertDatabaseHas('navigation_items', ['id' => $item->getKey()], 'app');
        $page->callMountedAction()->assertRedirect(NavigationItemResource::getUrl('index'));

        $this->assertDatabaseMissing('navigation_items', ['id' => $item->getKey()], 'app');
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::NavigationItemDeleted->value,
            'target_type' => 'navigation_item',
            'target_id' => $item->getKey(),
        ], 'app');
        $this->get(route('home'))->assertDontSee('Removable navigation link');
        Livewire::test(CreateNavigationItem::class)->assertActionDoesNotExist('delete');
    }

    public function test_admin_without_navigation_permissions_cannot_open_the_edit_page(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $item = $this->item();
        $this->get(NavigationItemResource::getUrl('edit', ['record' => $item]))->assertForbidden();
        $this->assertDatabaseHas('navigation_items', ['id' => $item->getKey()], 'app');
    }

    /** Build a public link to verify the deletion action uses the existing cache-invalidating editor. */
    private function item(): NavigationItem
    {
        $item = NavigationItem::query()->create([
            'key' => 'test.removable',
            'navigation_menu_id' => NavigationMenu::query()->where('key', 'topbar')->valueOrFail('id'),
            'link_type' => NavigationLinkType::SystemRoute,
            'route_name' => 'home',
            'audience' => NavigationAudience::Everyone,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $item->translations()->create(['locale' => 'en', 'label' => 'Removable navigation link']);

        return $item;
    }
}
