<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\ManageHouseMetadata;
use App\Domain\Auth\AdminRoleKey;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\GameHouses\Pages\EditGameHouse;
use App\Filament\Resources\GameHouses\Pages\ListGameHouses;
use App\Filament\Resources\GameHouses\Pages\ViewGameHouse;
use App\Filament\Resources\GameHouses\RelationManagers\RentAttemptsRelationManager;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharacterHousesRelationManager;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseRentBill;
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

    public function test_admin_can_replace_cli_rent_without_entering_an_audit_reason(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $house = $this->house();
        $house->update(['size' => 68]);
        $this->artisan('game:houses:set-rent', ['rate' => '70'])->assertSuccessful();
        $this->assertSame(4760, $house->refresh()->getEffectiveRent());

        Livewire::test(EditGameHouse::class, ['record' => $house->id])
            ->fillForm(['rent_override' => '5000.5', 'reason' => ''])
            ->call('save')->assertHasFormErrors(['rent_override' => 'integer'])
            ->fillForm(['rent_override' => '5000'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(5000, $house->refresh()->getEffectiveRent());
        $this->assertSame(100, $house->rent);
        $this->assertDatabaseHas('game_house_audits', [
            'house_id' => $house->id, 'admin_id' => $admin->id, 'reason' => 'Rent override updated in the admin panel.',
        ]);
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

    public function test_public_user_houses_tab_links_only_to_current_houses_for_that_account(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $owner = User::factory()->create();
        $scope = app(HouseConfiguration::class)->getScope();
        $house = $this->house();
        $guildHouse = $house->replicate()->fill([
            'external_id' => '2', 'name' => 'Guild hall', 'owner_kind' => 'guild',
            'owner_id' => '12', 'representative_id' => $house->owner_id,
        ]);
        $guildHouse->save();
        $guild = GameGuild::query()->create([
            ...$scope, 'external_id' => '12', 'name' => 'House Guild', 'name_normalized' => 'house guild',
            'data' => [], 'leader_id' => $house->owner_id, 'last_sync_run_id' => 1, 'observed_at' => now(),
        ]);
        $unrelated = $house->replicate()->fill(['external_id' => '3', 'owner_id' => '43']);
        $unrelated->save();
        $missing = $house->replicate()->fill(['external_id' => '4', 'source_missing_at' => now()]);
        $missing->save();

        GameCharacter::query()->create([
            ...$scope, 'external_character_id' => $house->owner_id, 'external_account_id' => '100',
            'name' => 'House Owner', 'name_normalized' => 'house owner', 'level' => 8, 'experience' => '4200',
            'vocation_key' => '4', 'sex_key' => 'male',
        ]);
        UserGameAccountLink::query()->create([
            ...$scope, 'user_id' => $owner->id, 'external_account_id' => '100', 'status' => 'active',
        ]);

        Livewire::withQueryParams(['relation' => 4])->test(ViewPublicUser::class, ['record' => $owner->id])
            ->assertSeeInOrder(['Character Operations', 'Game Character Houses']);
        Livewire::test(GameCharacterHousesRelationManager::class, [
            'ownerRecord' => $owner, 'pageClass' => ViewPublicUser::class,
        ])->assertCanSeeTableRecords([$house, $guildHouse])
            ->assertCanNotSeeTableRecords([$unrelated, $missing])
            ->assertSee('House Owner')
            ->assertSeeHtml('href="'.GameHouseResource::getUrl('view', ['record' => $house]).'"')
            ->assertSeeHtml('href="'.GameHouseResource::getUrl('view', ['record' => $guildHouse]).'"')
            ->assertSee('House Guild')
            ->assertSeeHtml('href="'.GameGuildResource::getUrl('view', ['record' => $guild]).'"');

        $guildUrl = 'href="'.GameGuildResource::getUrl('view', ['record' => $guild]).'"';
        $houseView = Livewire::withQueryParams(['relation' => 2])
            ->test(ViewGameHouse::class, ['record' => $guildHouse->id])
            ->assertSee('House Guild')->assertSeeHtml($guildUrl);
        $guildHouse->update(['owner_kind' => 'character', 'owner_id' => $house->owner_id,
            'guild_external_id' => $guild->external_id, 'representative_id' => null]);
        $houseView->call('$refresh')->assertSeeHtml($guildUrl);

        Livewire::test(GameCharacterHousesRelationManager::class, [
            'ownerRecord' => User::factory()->create(), 'pageClass' => ViewPublicUser::class,
        ])->assertCountTableRecords(0);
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

    public function test_admin_sorts_by_displayed_town_and_effective_rent(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        app()->setLocale('en');
        config()->set('game-houses.town_names', [2 => 'Abelia']);

        $native = $this->house();
        $native->update(['town_name' => 'Westport', 'rent' => 100]);
        $configured = $native->replicate();
        $configured->fill(['external_id' => '2', 'town_id' => '2', 'town_name' => null,
            'rent' => 20, 'rent_override' => 200])->save();
        $untitled = $native->replicate();
        $untitled->fill(['external_id' => '3', 'town_id' => '3', 'town_name' => null,
            'rent' => 500, 'rent_override' => 0])->save();

        Livewire::test(ListGameHouses::class)
            ->sortTable('town_name', 'asc')
            ->assertCanSeeTableRecords([$configured, $untitled, $native], inOrder: true)
            ->sortTable('town_name', 'desc')
            ->assertCanSeeTableRecords([$native, $untitled, $configured], inOrder: true)
            ->sortTable('effective_rent', 'asc')
            ->assertCanSeeTableRecords([$untitled, $native, $configured], inOrder: true)
            ->sortTable('effective_rent', 'desc')
            ->assertCanSeeTableRecords([$configured, $native, $untitled], inOrder: true);
    }

    public function test_admin_distinguishes_the_bill_due_date_from_the_next_collection(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'));
        $this->actingAs($admin, 'admin');
        $house = $this->house();
        $due = strtotime('2026-11-23 02:13:55 UTC');
        $retry = $due + 360;
        $house->update(['next_rent_at' => $due]);
        $bill = HouseRentBill::query()->create([
            'house_id' => $house->id, 'active_house_id' => $house->id, 'ownership_key' => 'character:42:',
            'state' => 'overdue', 'amount' => 100, 'due_at' => $due, 'next_attempt_at' => $retry,
            'interval_seconds' => 420, 'retry_seconds' => 360, 'grace_seconds' => 600,
            'maximum_attempts' => 2, 'maximum_warnings' => 1, 'failures' => 1,
        ]);

        $view = Livewire::withQueryParams(['relation' => 2])
            ->test(ViewGameHouse::class, ['record' => $house->id]);
        $view->assertSeeInOrder(['Current rent bill due date (UTC)', '2026-11-23 02:13',
            'Next collection attempt (UTC)', '2026-11-23 02:19'])
            ->assertDontSee('Next rent (UTC)');
        Livewire::test(ListGameHouses::class)->assertSee('2026-11-23 02:19')->assertDontSee('2026-11-23 02:13');

        $payer = User::factory()->create();
        $bill->attempts()->create(['bridge_operation_id' => str_repeat('A', 26), 'payer_id' => '42',
            'payer_name' => 'Former Payer', 'payer_account_id' => '51', 'public_user_id' => $payer->id,
            'state' => 'rejected', 'result_code' => 'insufficient_funds']);
        Livewire::test(RentAttemptsRelationManager::class, [
            'ownerRecord' => $house,
            'pageClass' => ViewGameHouse::class,
        ])
            ->assertSee('Former Payer')
            ->assertSeeHtml('href="'.PublicUserResource::getUrl('view', ['record' => $payer]).'"');

        $bill->update(['next_attempt_at' => null]);
        $view->call('$refresh')->assertSee('No attempt scheduled')->assertDontSee('2026-11-23 02:19');

        $bill->update(['active_house_id' => null, 'state' => 'paid']);
        $house->update(['next_rent_at' => $retry + 420]);
        $view->call('$refresh')->assertSeeInOrder(['Next rent (UTC)', '2026-11-23 02:26'])
            ->assertDontSee('Current rent bill due date (UTC)')->assertDontSee('No attempt scheduled');
    }

    private function house(): GameHouse
    {
        return GameHouse::query()->create([...app(HouseConfiguration::class)->getScope(), 'external_id' => '1',
            'name' => 'Test house', 'town_id' => '1', 'size' => 10, 'beds' => 1, 'rent' => 100,
            'owner_kind' => 'character', 'owner_id' => '42', 'native_bid' => 0, 'native_bid_end' => 0,
            'paid_until' => 0, 'warnings' => 0, 'last_sync_run_id' => 1, 'observed_at' => now()]);
    }
}
