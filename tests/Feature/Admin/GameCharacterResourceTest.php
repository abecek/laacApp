<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\GameCharacter\Admin\ListAdminGameCharacters;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameCharacters\GameCharacterResource;
use App\Filament\Resources\GameCharacters\Pages\ListGameCharacters;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Database\Seeders\AdminPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GameCharacterResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminPermissionSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_separate_page_lists_unlinked_hidden_and_protected_characters_and_supports_search(): void
    {
        $first = $this->character('Alpha Knight', '1');
        $second = $this->character('Hidden Druid', '2');
        $second->forceFill(['public_visible' => false, 'privileged' => true, 'source_missing_at' => now()])->save();
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView]), 'admin');

        $this->assertSame('https://laac.test/admin/game-characters', GameCharacterResource::getUrl());
        $this->assertTrue(GameCharacterResource::canAccess());
        $this->assertSame('Users', GameCharacterResource::getNavigationGroup());
        $this->assertSame('Game Characters', GameCharacterResource::getNavigationLabel());
        $this->assertGreaterThan(PublicUserResource::getNavigationSort(), GameCharacterResource::getNavigationSort());
        $table = Livewire::test(ListGameCharacters::class);
        $table->assertOk();
        $table->assertCanSeeTableRecords([$first, $second]);
        foreach (['name', 'vocation_name', 'level', 'privileged', 'deletionRequest.state',
            'deletionRequest.due_at', 'deletionRequest.last_error', 'public_visible'] as $column) {
            $table->assertTableColumnExists($column);
        }
        $table->searchTable('Hidden')->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);
    }

    public function test_owner_column_links_the_matching_public_user_and_preserves_unlinked_characters(): void
    {
        $user = User::factory()->create(['nickname' => 'Owner Knight']);
        $user->gameAccountLinks()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => '100', 'status' => 'active',
        ]);
        $linked = $this->character('Linked Knight', '1');
        $unlinked = $this->character('Unlinked Knight', '2');
        $unlinked->forceFill(['external_account_id' => '101'])->save();
        $otherProfile = $this->character('Other Profile Knight', '3');
        $otherProfile->forceFill(['driver_profile' => 'other-profile'])->save();
        $otherDriver = $this->character('Other Driver Knight', '4');
        $otherDriver->forceFill(['driver_key' => 'other-driver'])->save();
        $otherServer = $this->character('Other Server Knight', '5');
        $otherServer->forceFill(['server_key' => 'other-server'])->save();
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView]), 'admin');
        $component = Livewire::test(ListGameCharacters::class);
        $component->assertCanSeeTableRecords([$linked, $unlinked, $otherProfile, $otherDriver, $otherServer])
            ->assertSee($user->nickname)
            ->assertSeeHtml('href="'.PublicUserResource::getUrl('view', ['record' => $user]).'"')
            ->assertSee('No linked user');
        $records = app(ListAdminGameCharacters::class)->query()->get()->keyBy('id');
        $this->assertSame($user->id, (int) $records[$linked->id]->public_user_id);
        foreach ([$unlinked, $otherProfile, $otherDriver, $otherServer] as $character) {
            $this->assertNull($records[$character->id]->public_user_id);
            $this->assertNull($records[$character->id]->public_user_nickname);
        }
        $page = $component->instance();
        assert($page instanceof ListGameCharacters);
        $columns = array_keys($page->getTable()->getColumns());
        $this->assertSame('public_user_nickname', $columns[array_search('level', $columns, true) + 1]);
    }

    public function test_filters_cover_vocation_level_protection_and_public_visibility(): void
    {
        $rook = $this->character('Zero Knight', '1');
        $rook->forceFill(['level' => 0])->save();
        $druid = $this->character('Hidden Druid', '2');
        $druid->forceFill(['level' => 25, 'vocation_name' => 'Druid', 'public_visible' => false])->save();
        $staff = $this->character('Staff Knight', '3');
        $staff->forceFill(['level' => 100, 'privileged' => true])->save();
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView]), 'admin');

        Livewire::test(ListGameCharacters::class)->filterTable('vocation_name', 'Druid')
            ->assertCanSeeTableRecords([$druid])->assertCanNotSeeTableRecords([$rook, $staff])
            ->resetTableFilters()->assertCanSeeTableRecords([$rook, $druid, $staff]);
        Livewire::test(ListGameCharacters::class)->filterTable('level', ['minimum' => 0, 'maximum' => 0])
            ->assertCanSeeTableRecords([$rook])->assertCanNotSeeTableRecords([$druid, $staff]);
        Livewire::test(ListGameCharacters::class)->filterTable('level', ['minimum' => 25, 'maximum' => 100])
            ->assertCanSeeTableRecords([$druid, $staff])->assertCanNotSeeTableRecords([$rook]);
        Livewire::test(ListGameCharacters::class)->filterTable('privileged', true)
            ->assertCanSeeTableRecords([$staff])->assertCanNotSeeTableRecords([$rook, $druid]);
        Livewire::test(ListGameCharacters::class)->filterTable('public_visible', false)
            ->assertCanSeeTableRecords([$druid])->assertCanNotSeeTableRecords([$rook, $staff]);
        Livewire::test(ListGameCharacters::class)->filterTable('vocation_name', 'Knight')
            ->filterTable('privileged', false)->filterTable('public_visible', true)
            ->assertCanSeeTableRecords([$rook])->assertCanNotSeeTableRecords([$druid, $staff]);
        Livewire::test(ListGameCharacters::class)->filterTable('level', ['minimum' => 100, 'maximum' => 25])
            ->assertCanNotSeeTableRecords([$rook, $druid, $staff]);
        $this->assertSame(['Druid' => 'Druid', 'Knight' => 'Knight'],
            app(ListAdminGameCharacters::class)->vocationOptions());
    }

    public function test_owner_filter_supports_linked_and_unlinked_rows_without_cross_scope_matches(): void
    {
        $user = User::factory()->create(['nickname' => 'Scoped Owner']);
        $user->gameAccountLinks()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => '100', 'status' => 'active',
        ]);
        $linked = $this->character('Linked Knight', '1');
        $unlinked = $this->character('Other Knight', '2');
        $unlinked->forceFill(['driver_profile' => 'other-profile'])->save();
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView]), 'admin');
        Livewire::test(ListGameCharacters::class)->filterTable('public_user', ['owner' => (string) $user->id])
            ->assertCanSeeTableRecords([$linked])->assertCanNotSeeTableRecords([$unlinked]);
        Livewire::test(ListGameCharacters::class)->filterTable('public_user', ['owner' => 'unlinked'])
            ->assertCanSeeTableRecords([$unlinked])->assertCanNotSeeTableRecords([$linked]);
        Livewire::test(ListGameCharacters::class)->filterTable('public_user', ['owner' => '1 OR 1=1'])
            ->assertCanNotSeeTableRecords([$linked, $unlinked]);
        $reader = app(ListAdminGameCharacters::class);
        $this->assertSame('Scoped Owner', $reader->searchOwners('Scoped')[$user->id]);
        $this->assertSame('Scoped Owner', $reader->searchOwners((string) $user->id)[$user->id]);
        $this->assertSame(['unlinked' => 'No linked user'], $reader->searchOwners('%'));
    }

    public function test_invalid_level_bounds_fail_closed_instead_of_becoming_query_fragments(): void
    {
        $character = $this->character('Safe Knight', '1');
        $reader = app(ListAdminGameCharacters::class);
        foreach ([['1 OR 1=1', null], [-1, null], [null, 4_294_967_296], [[], null]] as [$minimum, $maximum]) {
            $this->assertFalse($reader->inLevelRange($reader->query(), $minimum, $maximum)->exists());
        }
        $this->assertTrue($reader->inLevelRange($reader->query(), null, null)->whereKey($character->id)->exists());
    }

    public function test_global_list_paginates_without_loading_every_character(): void
    {
        foreach (range(1, 12) as $id) {
            $this->character('Knight '.$id, (string) $id);
        }
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView]), 'admin');
        $component = Livewire::test(ListGameCharacters::class)->set('tableRecordsPerPage', 10);
        $page = $component->instance();
        assert($page instanceof ListGameCharacters);
        $this->assertCount(10, $page->getTableRecords());
        $component->call('gotoPage', 2);
        $page = $component->instance();
        assert($page instanceof ListGameCharacters);
        $this->assertCount(2, $page->getTableRecords());
    }

    public function test_no_permission_cannot_access_the_page_or_see_its_navigation_item(): void
    {
        $this->actingAs($this->admin([]), 'admin');
        $this->assertFalse(GameCharacterResource::canAccess());
        $this->assertFalse(GameCharacterResource::canViewAny());
        $labels = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())
            ->map(fn ($item) => $item->getLabel())->all();
        $this->assertNotContains('Game Characters', $labels);
        Livewire::test(ListGameCharacters::class)->assertForbidden();
    }

    public function test_readers_cannot_change_visibility_and_managers_use_the_audited_action(): void
    {
        $character = $this->character('Visible Knight', '1');
        $this->actingAs($this->admin([AdminPermissionKey::PublicUsersView]), 'admin');
        $table = Livewire::test(ListGameCharacters::class);
        $table->assertCanSeeTableRecords([$character]);
        $page = $table->instance();
        assert($page instanceof ListGameCharacters);
        $this->assertTrue($page->getTable()->getColumn('public_visible')->isDisabled());
        $this->assertFalse(GameCharacterResource::canCreate());
        $this->assertFalse(GameCharacterResource::canEdit($character));
        $this->assertFalse(GameCharacterResource::canDelete($character));

        $actor = $this->admin([
            AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameCharactersVisibilityManage,
        ]);
        $this->actingAs($actor, 'admin');
        Livewire::test(ListGameCharacters::class)
            ->call('updateTableColumnState', 'public_visible', (string) $character->id, false);
        $this->assertFalse($character->refresh()->public_visible);
        $this->assertDatabaseHas('game_character_visibility_audit', [
            'character_id' => $character->id, 'admin_id' => $actor->id, 'public_visible' => false,
        ]);
    }

    /**
     * Create an isolated ACL role without granting unrelated admin or write permissions.
     *
     * @param  list<AdminPermissionKey>  $permissions
     */
    private function admin(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'characters-test-'.AdminRole::query()->count(), 'name' => 'Reader',
        ]);
        $keys = array_map(fn (AdminPermissionKey $permission): string => $permission->value, $permissions);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', $keys)->pluck('id'));
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }

    /** Seed a published character whose game account is intentionally not linked to a portal user. */
    private function character(string $name, string $id): GameCharacter
    {
        return GameCharacter::query()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => $id, 'external_account_id' => '100', 'name' => $name,
            'name_normalized' => strtolower($name), 'level' => 8, 'experience' => '4200', 'vocation_key' => '4',
            'vocation_name' => 'Knight', 'sex_key' => 'male', 'visible' => true, 'privileged' => false,
        ]);
    }
}
