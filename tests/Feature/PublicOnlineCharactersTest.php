<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\ReadPublicOnlineSnapshot;
use App\Livewire\Public\GameCharacter\CharacterOnline;
use App\Models\GameDriver\GameCharacter;
use Database\Seeders\SeoPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PublicOnlineCharactersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        config()->set('game-driver.server_key', 'primary');
        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
        ]);
    }

    public function test_unavailable_empty_and_stale_are_distinct_and_profile_status_is_conservative(): void
    {
        $reader = app(ReadPublicOnlineSnapshot::class);
        $this->assertNull($reader->list(50, 1)->observedAt);
        $this->assertNull($reader->status('1'));
        $this->snapshot();
        $this->assertNotNull($reader->list(50, 1)->observedAt);
        $this->assertSame(0, $reader->list(50, 1)->characters->total());
        $this->assertFalse($reader->status('1'));
        $this->travel(181)->seconds();
        $this->assertTrue($reader->list(50, 1)->stale);
        $this->assertNull($reader->status('1'));
        config()->set('game-driver.profile', 'tfs-1.6');
        $this->assertNull($reader->list(50, 1)->observedAt);
    }

    public function test_online_uses_both_projection_and_fresh_source_visibility_without_ownership(): void
    {
        $this->snapshot();
        $this->character(1, 'Alpha');
        $this->character(2, 'Hidden', ['visible' => false]);
        $this->character(3, 'Staff', ['privileged' => true]);
        $this->character(4, 'Missing', ['source_missing_at' => now()]);
        $this->character(5, 'New Staff', [], ['privileged' => true]);
        $this->character(6, 'New Hidden', [], ['visible' => false]);
        $this->character(7, 'Old Run', [], ['last_sync_run_id' => 99]);
        $this->character(8, 'Wrong Profile', ['driver_profile' => 'tfs-1.6']);
        DB::connection('app')->table('game_online_characters')->insert([
            'server_key' => 'primary', 'external_character_id' => 'not-imported', 'observed_at' => now(),
            'visible' => true, 'privileged' => false, 'last_sync_run_id' => 1,
        ]);

        $page = app(ReadPublicOnlineSnapshot::class)->list(50, 1);

        $this->assertSame(['Alpha'], $page->characters->pluck('name')->all());
        $this->assertTrue(app(ReadPublicOnlineSnapshot::class)->status('1'));
    }

    public function test_livewire_paginates_and_resets_page_and_rejects_invalid_page_size(): void
    {
        $this->snapshot();
        foreach (range(1, 26) as $id) {
            $this->character($id, sprintf('Player %02d', $id));
        }
        Livewire::test(CharacterOnline::class)->set('perPage', 25)->assertSee('Player 01')->assertDontSee('Player 26')
            ->call('gotoPage', 2)->assertSee('Player 26')->set('perPage', 100)
            ->assertSet('paginators.page', 1)->assertSee('Player 01')->set('perPage', 900)->assertSet('perPage', 50);
    }

    public function test_localized_routes_seo_and_profiles_read_only_the_app_database(): void
    {
        $this->seed(SeoPageSeeder::class);
        $this->snapshot();
        $this->character(1, 'Alpha');
        DB::listen(function ($query): void {
            $this->assertSame('app', $query->connectionName);
        });

        $this->get('/characters/online')->assertOk()->assertSee('Alpha')
            ->assertSee('href="https://laac.test/characters/Alpha"', false);
        $this->get('/characters/online?page=2')->assertOk()->assertSee('noindex', false);
        $this->get('/pl/characters/online')->assertOk()->assertSee('Gracze online');
        $this->get('/br/characters/online')->assertOk()->assertSee('Jogadores online');
        $this->get('/characters/Alpha')->assertOk()->assertViewHas('character', fn ($item) => $item->online === true);
        $this->travel(181)->seconds();
        $this->get('/characters/online')->assertOk()->assertSee('may be outdated')->assertSee('Alpha');
        $this->get('/characters/Alpha')->assertOk()->assertViewHas('character', fn ($item) => $item->online === null);
    }

    /** @param array<string, mixed> $overrides @param array<string, mixed> $online */
    private function character(int $id, string $name, array $overrides = [], array $online = []): void
    {
        GameCharacter::query()->create(array_replace([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => (string) $id, 'external_account_id' => 'unlinked-'.$id,
            'name' => $name, 'name_normalized' => strtolower($name), 'level' => 10, 'experience' => '100',
            'vocation_key' => '0', 'vocation_name' => 'None', 'sex_key' => 'male', 'visible' => true,
            'privileged' => false,
        ], $overrides));
        DB::connection('app')->table('game_online_characters')->insert(array_replace([
            'server_key' => 'primary', 'external_character_id' => (string) $id, 'observed_at' => now(),
            'visible' => true, 'privileged' => false, 'last_sync_run_id' => 1,
        ], $online));
    }

    private function snapshot(): void
    {
        DB::connection('app')->table('game_sync_runs')->insert([
            'id' => 1, 'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'dataset' => 'online', 'mode' => 'snapshot', 'status' => 'completed',
            'started_at' => now(), 'completed_at' => now(),
        ]);
        DB::connection('app')->table('game_sync_checkpoints')->insert([
            'server_key' => 'primary', 'dataset' => 'online', 'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6', 'last_run_id' => 1, 'last_successful_sync_at' => now(),
        ]);
    }
}
