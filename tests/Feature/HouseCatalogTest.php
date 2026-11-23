<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\HouseQueries;
use App\Application\GameHouse\ReadHouseOwnership;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Livewire\Public\GameHouse\AccountHouses;
use App\Livewire\Public\GameHouse\HouseCatalog;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Support\GameDriver\FakeHouseDriver;
use Tests\TestCase;

class HouseCatalogTest extends TestCase
{
    use RefreshDatabase;

    private FakeHouseDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'house-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeHouseDriver;
        $this->driver->snapshot = new HouseSnapshotData([$this->house()]);
        app(GameDriverRegistry::class)->register('house-test', fn () => $this->driver);
    }

    public function test_snapshot_dry_run_does_not_publish_or_record_runs(): void
    {
        $this->artisan('game:sync:houses', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('game_houses', 0);
        $this->assertDatabaseCount('game_sync_runs', 0);
    }

    public function test_sync_works_when_public_module_and_bridge_are_disabled_and_preserves_local_metadata(): void
    {
        config()->set(['game-houses.enabled' => false, 'game-bridge.enabled' => false]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house = GameHouse::query()->sole();
        $house->update(['local_type' => 'guild_house']);
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['name' => 'Updated house', 'owner_id' => '12']),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house->refresh();
        $this->assertSame('Updated house', $house->name);
        $this->assertSame('guild_house', $house->local_type);
        $this->assertSame('12', $house->owner_id);
        $this->assertNull($house->source_missing_at);
    }

    public function test_failure_or_truncation_never_marks_current_houses_missing(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->driver->fail = true;
        $this->artisan('game:sync:houses')->assertFailed();
        $this->assertNull(GameHouse::query()->sole()->source_missing_at);
        $this->driver->fail = false;
        $this->driver->snapshot = new HouseSnapshotData([$this->house(), $this->house()]);
        $this->artisan('game:sync:houses')->assertFailed();
        $this->assertNull(GameHouse::query()->sole()->source_missing_at);
        $this->driver->snapshot = new HouseSnapshotData([$this->house(['size' => -1])]);
        $this->artisan('game:sync:houses')->assertFailed();
        $this->assertSame(40, GameHouse::query()->sole()->size);
    }

    public function test_older_ownership_observation_cannot_restore_the_previous_owner(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['owner_id' => '12', 'ownership_revision' => '17', 'acquisition_price' => 300]),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['owner_id' => '8', 'ownership_revision' => '16', 'acquisition_price' => 100]),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();

        $house = GameHouse::query()->sole();
        $this->assertSame('12', $house->owner_id);
        $this->assertSame('17', $house->ownership_revision);
        $this->assertSame(300, $house->acquisition_price);
        $this->assertNull($house->source_missing_at);
    }

    public function test_complete_empty_snapshot_marks_missing_and_reappearance_restores_same_local_row(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house = GameHouse::query()->sole();
        $house->update(['local_type' => 'guild_house']);
        $this->driver->snapshot = new HouseSnapshotData([]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->assertNotNull($house->refresh()->source_missing_at);
        $this->get('/houses/'.$house->id)->assertNotFound();
        $this->driver->snapshot = new HouseSnapshotData([$this->house()]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $this->assertNull($house->refresh()->source_missing_at);
        $this->assertSame('guild_house', $house->local_type);
        $this->assertDatabaseCount('game_houses', 1);
    }

    public function test_localized_catalog_details_and_disabled_routes(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $id = GameHouse::query()->sole()->id;
        $this->get('/houses')->assertOk()->assertSee('Harbour View');
        $this->get('/houses/'.$id)->assertOk()->assertSee('40 sqm');
        $this->get('/pl/houses')->assertOk()->assertSee('Domy');
        $this->get('/br/houses')->assertOk()->assertSee('Casas');
        $this->get('/houses/999999')->assertNotFound();
        config()->set('game-houses.enabled', false);
        $this->get('/houses')->assertNotFound();
        $this->get('/houses/'.$id)->assertNotFound();
        Livewire::test(HouseCatalog::class)->assertNotFound();
    }

    public function test_house_profile_component_and_shared_back_link_preserve_filtered_return_target(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house = GameHouse::query()->sole();
        $listing = url('/houses?sort=size_desc&page=2');
        $this->withHeader('referer', $listing)->get('/houses/'.$house->id)
            ->assertOk()->assertSee('data-public-back-link', false)->assertSee($listing)
            ->assertSee('data-public-back-link class="text-sm font-medium text-amber-300 transition '
                .'hover:text-amber-200"', false)
            ->assertSee('Harbour View')->assertSee('40 sqm')->assertSee('(12.5 gold/sqm)');

        $preview = $this->blade(
            '<x-house.profile :$house :$presentation :heading-level="2" />',
            ['house' => $house, 'presentation' => app(HouseQueries::class)],
        );
        $preview->assertSee('<h2', false)->assertDontSee('<h1', false)->assertSee('Harbour View');
    }

    public function test_filters_literal_search_order_and_profile_isolation(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([$this->house(),
            $this->house(['external_id' => '2', 'name' => 'Hill Hut', 'town_id' => '2', 'size' => 10,
                'owner_id' => '12']),
            $this->house(['external_id' => '3', 'name' => 'Auction home',
                'native_bid_end' => now()->timestamp + 100])]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $queries = app(HouseQueries::class);
        $this->assertSame(3, $queries->getPage('', '', '', '', 'size_desc', 25, 1)->total());
        $this->assertSame(1, $queries->getPage('', '', '', 'free', 'name', 25, 1)->total());
        $this->assertSame(1, $queries->getPage('', '', '', 'auction', 'name', 25, 1)->total());
        $this->assertSame(1, $queries->getPage('', '2', '', 'owned', 'name', 25, 1)->total());
        $this->assertSame(0, $queries->getPage('%', '', '', '', 'name', 25, 1)->total());
        $this->assertSame(0, $queries->getPage("' OR 1=1 --", '', '', '', 'name', 25, 1)->total());
        Livewire::test(HouseCatalog::class)->set('perPage', 1)->call('applyFilters')
            ->assertSee('Auction home')->assertDontSee('Harbour View');
        config()->set('game-driver.profile', 'other');
        $this->assertSame(0, app(HouseQueries::class)->getCurrentQuery()->count());
    }

    public function test_native_type_wins_over_local_classification_and_fallback_town_name_is_escaped(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([$this->house(['town_name' => null,
            'source_type' => 'guild_house', 'owner_kind' => 'guild', 'owner_id' => '123'])]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        config()->set('game-houses.town_names.1', '<script>Town</script>');
        $house = GameHouse::query()->sole();
        $this->assertSame('Guild house', app(HouseQueries::class)->getType($house));
        $this->get('/houses/'.$house->id)->assertOk()->assertSee('&lt;script&gt;Town&lt;/script&gt;', false)
            ->assertDontSee('<script>Town</script>', false);
    }

    public function test_stale_snapshot_has_visible_warning_and_read_write_does_not_expose_unsafe_bidding(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house = GameHouse::query()->sole();
        $house->update(['observed_at' => now()->subHour()]);
        config()->set('game-houses.mode', 'read_write');
        $this->get('/houses/'.$house->id)->assertOk()->assertSee('House information may be outdated.')
            ->assertDontSee('Place bid');
        $this->assertFalse(GameHouseResource::canCreate());
        $this->assertFalse(GameHouseResource::canDelete($house));
    }

    public function test_invalid_mode_is_not_silently_treated_as_write_mode(): void
    {
        config()->set('game-houses.mode', 'read-write');
        $this->expectException(InvalidArgumentException::class);
        app(HouseConfiguration::class)->getMode();
    }

    public function test_listing_toolbar_updates_immediately_resets_pagination_and_keeps_draft_filters_separate(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['name' => 'House A Small', 'size' => 10]),
            $this->house(['external_id' => '2', 'name' => 'House B Medium', 'size' => 20]),
            $this->house(['external_id' => '3', 'name' => 'House C Large', 'size' => 30]),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $page = Livewire::test(HouseCatalog::class)->set('perPage', 1)->call('setPage', 2)
            ->assertSee('House B Medium');
        $page->set('searchDraft', 'House B')->set('sort', 'size_desc')
            ->assertSet('paginators.page', 1)->assertSet('search', '')
            ->assertSee('House C Large')->assertDontSee('House B Medium');
        $page->call('setPage', 2)->set('perPage', 2)->assertSet('paginators.page', 1)
            ->assertSee('House C Large')->assertSee('House B Medium')->assertDontSee('House A Small');
        $page->call('applyFilters')->assertSet('search', 'House B')->assertSee('House B Medium')
            ->assertDontSee('House C Large');
        $page->set('sort', 'name; DROP TABLE game_houses')->assertHasErrors(['sort']);
        $page->set('sort', 'name')->set('perPage', 101)->assertHasErrors(['perPage']);
        $this->assertDatabaseCount('game_houses', 3);
    }

    public function test_reset_filters_clears_applied_and_invalid_draft_values_but_preserves_listing_controls(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $page = Livewire::test(HouseCatalog::class)->set('sort', 'size_asc')->set('perPage', 50)
            ->set('searchDraft', 'Harbour')->set('townDraft', '1')->set('typeDraft', 'guild_house')
            ->set('stateDraft', 'free')->call('applyFilters')->assertSet('type', 'guild_house')
            ->set('townDraft', 'invalid')->call('applyFilters')->assertHasErrors(['townDraft'])
            ->call('setPage', 2)->call('resetFilters')->assertHasNoErrors()
            ->assertSet('sort', 'size_asc')->assertSet('perPage', 50)->assertSet('paginators.page', 1)
            ->assertSee('Harbour View');
        foreach (['search', 'town', 'type', 'state', 'searchDraft', 'townDraft', 'typeDraft', 'stateDraft'] as $field) {
            $page->assertSet($field, '');
        }
        $this->get('/pl/houses')->assertOk()->assertSee('Wyczyść filtry');
        $this->get('/br/houses')->assertOk()->assertSee('Limpar filtros');
    }

    public function test_sort_and_page_size_belong_to_listing_and_scroll_uses_shared_theme_styles(): void
    {
        $this->artisan('game:sync:houses')->assertSuccessful();
        $html = $this->get('/houses')->assertOk()->getContent();
        $this->assertIsString($html);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $liveSelects = 'select[@*[name()="wire:model.live"]="sort" or @*[name()="wire:model.live"]="perPage"]';
        $this->assertSame(2.0, $xpath->evaluate('count(//*[@data-house-listing-toolbar]//'.$liveSelects.')'));
        $this->assertSame(0.0, $xpath->evaluate('count(//form//'.$liveSelects.')'));
        $this->assertSame(6.0, $xpath->evaluate('count(//table/thead/tr/th)'));
        $this->assertSame(1.0, $xpath->evaluate('count(//table/tbody/tr[contains(@class,"even:bg-stone-800/40")])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//table/thead/tr/th[normalize-space(.)="Type"])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//form//select[@*[name()="wire:model"]="typeDraft"])'));
        $this->assertSame(1.0, $xpath->evaluate(
            'count(//*[@role="region" and @tabindex="0" and contains(@class,"theme-scrollbar")]//table)',
        ));
    }

    public function test_base_purchase_price_is_separate_from_rent_and_updates_without_a_new_sync(): void
    {
        config()->set(['game-houses.mode' => 'read', 'game-houses.native_price_per_sqm' => 1000]);
        $this->driver->snapshot = new HouseSnapshotData([$this->house(['size' => 59, 'rent' => 0])]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house = GameHouse::query()->sole();
        $this->get('/houses')->assertOk()->assertSee('Price')->assertSee('59,000 gold');
        $this->get('/houses/'.$house->id)->assertOk()->assertSee('Base purchase price')->assertSee('59,000 gold');
        config()->set('game-houses.native_price_per_sqm', 500);
        $this->get('/houses')->assertOk()->assertSee('29,500 gold')->assertDontSee('59,000 gold');
        $this->get('/pl/houses')->assertOk()->assertSee('Cena');
        $this->get('/br/houses')->assertOk()->assertSee('Preço');
        $this->assertSame(0, $house->refresh()->rent);
        $this->assertDatabaseCount('game_sync_runs', 1);
    }

    public function test_guild_house_catalog_displays_and_sorts_by_effective_rent(): void
    {
        config()->set('game-houses.mode', 'read');
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['external_id' => '1', 'name' => 'Overridden hall', 'source_type' => 'guild_house',
                'rent' => 0]),
            $this->house(['external_id' => '2', 'name' => 'Native rent hall', 'source_type' => 'guild_house',
                'rent' => 450]),
            $this->house(['external_id' => '3', 'name' => 'Free hall', 'source_type' => 'guild_house',
                'rent' => 900]),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $overriddenHall = GameHouse::query()->where('name', 'Overridden hall')->sole();
        $overriddenHall->update(['rent_override' => 1200]);
        $this->get('/houses/'.$overriddenHall->id)->assertOk()->assertSee('(30 gold/sqm)');
        GameHouse::query()->where('name', 'Free hall')->update(['rent_override' => 0]);

        $this->get('/houses?type=guild_house&sort=rent_desc')->assertOk()
            ->assertSeeInOrder(
                ['Overridden hall', '1,200 gold', 'Native rent hall', '450 gold', 'Free hall', '>0 gold</td>'],
                false,
            )
            ->assertDontSee('900 gold');

        $queries = app(HouseQueries::class);
        $this->assertSame(['Free hall'],
            $queries->getPage('', '', 'guild_house', '', 'rent_asc', 1, 1)->pluck('name')->all());
        $this->assertSame(['Overridden hall'],
            $queries->getPage('', '', 'guild_house', '', 'rent_desc', 1, 1)->pluck('name')->all());
    }

    public function test_price_sorting_applies_before_pagination_and_keeps_unknown_prices_last(): void
    {
        config()->set(['game-houses.mode' => 'read', 'game-houses.native_price_per_sqm' => 1000]);
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['external_id' => '1', 'name' => 'Large', 'size' => 90]),
            $this->house(['external_id' => '2', 'name' => 'Unknown', 'size' => 0]),
            $this->house(['external_id' => '3', 'name' => 'Small', 'size' => 10]),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $queries = app(HouseQueries::class);
        $this->assertSame(['Small', 'Large', 'Unknown'],
            $queries->getPage('', '', '', '', 'price_asc', 25, 1)->pluck('name')->all());
        $this->assertSame(['Large', 'Small', 'Unknown'],
            $queries->getPage('', '', '', '', 'price_desc', 25, 1)->pluck('name')->all());
        Livewire::test(HouseCatalog::class)->set('perPage', 1)->set('sort', 'price_asc')
            ->assertHasNoErrors()->assertSee('Small')->assertDontSee('Large');
        foreach ([0, null, 'invalid'] as $rate) {
            config()->set('game-houses.native_price_per_sqm', $rate);
            $names = $queries->getPage('', '', '', '', 'price_desc', 25, 1)->pluck('name')->all();
            $this->assertSame($rate === 0 ? ['Large', 'Small', 'Unknown'] : ['Large', 'Unknown', 'Small'], $names);
        }
    }

    public function test_private_account_houses_and_public_owner_respect_ownership_and_visibility(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([$this->house(['owner_id' => '42'])]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $user = User::factory()->create();
        $user->gameAccountLinks()->create([...app(HouseConfiguration::class)->getScope(),
            'external_account_id' => '100', 'status' => 'active']);
        $character = GameCharacter::query()->create([...app(HouseConfiguration::class)->getScope(),
            'external_character_id' => '42', 'external_account_id' => '100', 'name' => 'House Owner',
            'name_normalized' => 'house owner', 'level' => 30, 'experience' => '4200', 'vocation_key' => '4',
            'vocation_name' => 'Knight', 'sex_key' => 'male', 'visible' => true, 'public_visible' => true,
            'privileged' => false]);
        $ownership = app(ReadHouseOwnership::class);
        $house = GameHouse::query()->sole();
        $this->assertSame('House Owner', $ownership->getPublicOwner($house)['name']);
        $this->assertCount(1, $ownership->getAccountHouses($user));
        $this->assertCount(0, $ownership->getAccountHouses(User::factory()->create()));
        $this->actingAs($user);
        $ownerUrl = public_route('characters.show', ['characterName' => 'House Owner']);
        Livewire::test(AccountHouses::class)
            ->assertSeeHtmlInOrder(['Harbour View', 'href="'.$ownerUrl.'">House Owner</a>)']);
        $character->forceFill(['public_visible' => false])->save();
        $this->assertNull($ownership->getPublicOwner($house));
        $this->get('/houses/'.$house->id)->assertOk()->assertDontSee('House Owner');
        $this->assertCount(1, $ownership->getAccountHouses($user));
        Livewire::test(AccountHouses::class)->assertSee('(House Owner)')->assertDontSee($ownerUrl);
        $user->gameAccountLinks()->update(['status' => 'disabled']);
        $this->assertCount(0, $ownership->getAccountHouses($user));
    }

    public function test_expired_native_auction_is_not_presented_as_a_free_house(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([$this->house(['native_bid_end' => now()->timestamp - 10])]);
        $this->artisan('game:sync:houses')->assertSuccessful();
        $house = GameHouse::query()->sole();
        $queries = app(HouseQueries::class);
        $this->assertSame('Awaiting auction settlement', $queries->getState($house));
        $this->assertSame(0, $queries->getPage('', '', '', 'free', 'name', 25, 1)->total());
    }

    public function test_pagination_uses_public_theme_and_keeps_navigation_scoped_to_results(): void
    {
        $this->driver->snapshot = new HouseSnapshotData([
            $this->house(['name' => 'First house']),
            $this->house(['external_id' => '2', 'name' => 'Second house']),
        ]);
        $this->artisan('game:sync:houses')->assertSuccessful();

        Livewire::test(HouseCatalog::class)->set('perPage', 1)
            ->assertSee('border-amber-400 bg-amber-400', false)
            ->assertSee('#house-results', false)
            ->assertDontSee('bg-white', false)
            ->assertSee('First house')->assertDontSee('Second house')
            ->call('nextPage')->assertSet('paginators.page', 2)
            ->assertSee('Second house')->assertDontSee('First house')
            ->call('previousPage')->assertSet('paginators.page', 1);
    }

    /** @return array<string, mixed> */
    private function house(array $overrides = []): array
    {
        return [...['external_id' => '1', 'name' => 'Harbour View', 'town_id' => '1', 'town_name' => 'Thais',
            'size' => 40, 'beds' => 2, 'rent' => 500, 'owner_kind' => 'character', 'owner_id' => null,
            'representative_id' => null, 'source_type' => null, 'native_bid' => 0, 'native_bid_end' => 0,
            'paid_until' => 0, 'warnings' => 0], ...$overrides];
    }
}
