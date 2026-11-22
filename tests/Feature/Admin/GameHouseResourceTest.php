<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\ManageHouseMetadata;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\GameHouses\Pages\EditGameHouse;
use App\Filament\Resources\GameHouses\Pages\ListGameHouses;
use App\Filament\Resources\GameHouses\Pages\ViewGameHouse;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GameHouseResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutVite();
    }

    public function test_admin_grid_and_audited_edit_never_update_source_owner(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $house = $this->house();
        Livewire::test(ListGameHouses::class)->assertCanSeeTableRecords([$house]);
        Livewire::test(EditGameHouse::class, ['record' => $house->id])
            ->fillForm(['local_type' => 'guild_house', 'reason' => 'Marked by the map author'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('guild_house', $house->refresh()->local_type);
        $this->assertSame('42', $house->owner_id);
        $this->assertDatabaseHas('game_house_audits', ['house_id' => $house->id, 'admin_id' => $admin->id,
            'reason' => 'Marked by the map author']);
        $this->assertFalse(GameHouseResource::canDelete($house));
    }

    public function test_owner_name_links_to_the_public_account_and_survives_livewire_refresh(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $house = $this->house();
        GameCharacter::query()->create([
            ...app(HouseConfiguration::class)->getScope(),
            'external_character_id' => $house->owner_id,
            'external_account_id' => '100',
            'name' => 'House Owner',
            'name_normalized' => 'house owner',
            'level' => 8,
            'experience' => '4200',
            'vocation_key' => '4',
            'sex_key' => 'male',
        ]);

        $owner = User::factory()->create();
        $ownerUrl = 'href="'.PublicUserResource::getUrl('view', ['record' => $owner]).'"';
        $view = Livewire::withQueryParams(['relation' => 1])
            ->test(ViewGameHouse::class, ['record' => $house->id])
            ->assertSee('House Owner')
            ->assertDontSeeHtml($ownerUrl);

        UserGameAccountLink::query()->create([
            ...app(HouseConfiguration::class)->getScope(),
            'user_id' => $owner->id,
            'external_account_id' => '100',
            'status' => 'active',
        ]);

        $view->call('$refresh')
            ->assertSee('House Owner')
            ->assertSeeHtml($ownerUrl);
        Livewire::test(ListGameHouses::class)
            ->searchTable('House Owner')
            ->assertCanSeeTableRecords([$house])
            ->assertSeeHtml($ownerUrl);
    }

    /** @param list<int> $sizes */
    #[DataProvider('sizeRanges')]
    public function test_size_filter_has_inclusive_optional_bounds(mixed $minimum, mixed $maximum, array $sizes): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $base = $this->house();
        foreach ([0, 20, 100] as $size) {
            $house = $base->replicate();
            $house->external_id = (string) ($size + 2);
            $house->size = $size;
            $house->save();
        }
        $houses = GameHouse::all();
        Livewire::test(ListGameHouses::class)
            ->filterTable('size', ['minimum' => $minimum, 'maximum' => $maximum])
            ->assertCountTableRecords(count($sizes))
            ->assertCanSeeTableRecords($houses->whereIn('size', $sizes))
            ->assertCanNotSeeTableRecords($houses->whereNotIn('size', $sizes))
            ->removeTableFilter('size')->assertCountTableRecords(4);
    }

    /** @return array<string, array{mixed, mixed, list<int>}> */
    public static function sizeRanges(): array
    {
        return [
            'both bounds inclusive' => ['10', '20', [10, 20]],
            'minimum only' => ['20', null, [20, 100]],
            'maximum only' => [null, '10', [0, 10]],
            'empty bounds' => ['', '', [0, 10, 20, 100]],
            'zero is a bound' => ['0', '0', [0]],
            'reversed bounds' => ['20', '10', []],
            'negative bound' => ['-1', null, []],
            'fractional bound' => ['1.5', null, []],
            'malformed bound' => [['10'], null, []],
            'out of range' => ['4294967296', null, []],
        ];
    }

    public function test_unauthorized_admin_cannot_open_or_bypass_metadata_action(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $house = $this->house();
        $this->get(GameHouseResource::getUrl('edit', ['record' => $house]))->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ManageHouseMetadata::class)->update($house->id, 'guild_house', 'Forged request');
    }

    public function test_source_defined_type_cannot_be_overridden_by_admin(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $house = $this->house();
        $house->update(['source_type' => 'house']);
        $this->expectException(ValidationException::class);
        app(ManageHouseMetadata::class)->update($house->id, 'guild_house', 'Attempt to override native type');
    }

    private function house(): GameHouse
    {
        return GameHouse::query()->create([...app(HouseConfiguration::class)->getScope(), 'external_id' => '1',
            'name' => 'Test house', 'town_id' => '1', 'size' => 10, 'beds' => 1, 'rent' => 100,
            'owner_kind' => 'character', 'owner_id' => '42', 'native_bid' => 0, 'native_bid_end' => 0,
            'paid_until' => 0, 'warnings' => 0, 'last_sync_run_id' => 1, 'observed_at' => now()]);
    }
}
