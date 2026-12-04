<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use App\Application\GameCharacter\Highscores\ListPublicCharacterHighscores;
use App\Application\GameCharacter\ListPublicVocationGroups;
use App\Application\GameCharacter\Online\ReadPublicOnlineSnapshot;
use App\Application\GameDriver\GameSyncLock;
use App\Domain\GameDriver\GameSyncDataset;
use App\Livewire\Public\GameCharacter\CharacterOnline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsProfileFactory;
use Laac\TfsGameDriver\TfsProfileRegistry;
use Livewire\Livewire;
use Tests\TestCase;

class DemoOnlineCharactersCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.env', 'local');
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        config()->set('game-driver.server_key', 'primary');
        config()->set('game-vocations.profiles', [
            'nekiro-1.5-8.6' => [
                'catalog_path' => __DIR__.'/../Support/GameDriver/demo-vocations.xml',
                'public_aliases' => ['20' => '12'],
            ],
        ]);
        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
        ]);
    }

    public function test_default_fixtures_support_real_online_pagination_without_game_database_queries(): void
    {
        DB::listen(function ($query): void {
            $this->assertSame('app', $query->connectionName);
        });
        $this->artisan('game:demo:online')->expectsOutputToContain('Created 125 demo')->assertSuccessful();
        $reader = app(ReadPublicOnlineSnapshot::class);
        $this->assertSame(125, $reader->list(50, 1)->characters->total());
        $this->assertSame(25, $reader->list(50, 3)->characters->count());
        $this->assertFalse($reader->list(50, 1)->stale);
        Livewire::test(CharacterOnline::class)->set('perPage', 100)
            ->assertSee('LAAC Demo Online 00100')->assertDontSee('LAAC Demo Online 00101')
            ->call('gotoPage', 2)->assertSee('LAAC Demo Online 00125')
            ->set('perPage', 25)->assertSet('paginators.page', 1)
            ->assertSee('LAAC Demo Online 00025')->assertDontSee('LAAC Demo Online 00026');
    }

    public function test_regeneration_and_cleanup_preserve_real_rows_and_a_newer_real_checkpoint(): void
    {
        $connection = DB::connection('app');
        $realRun = $connection->table('game_sync_runs')->insertGetId([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'dataset' => 'online', 'mode' => 'snapshot', 'status' => 'completed', 'started_at' => now(),
        ]);
        $connection->table('game_online_characters')->insert([
            'server_key' => 'primary', 'external_character_id' => '123', 'observed_at' => now(),
            'visible' => true, 'privileged' => false, 'last_sync_run_id' => $realRun,
        ]);
        $this->artisan('game:demo:online', ['--count' => '10'])->assertSuccessful();
        $this->artisan('game:demo:online', ['--count' => '26'])->assertSuccessful();
        $this->assertDatabaseCount('game_characters', 26);
        $this->assertDatabaseCount('game_character_skills', 26 * 8);
        $this->assertDatabaseCount('game_online_characters', 27);
        $this->assertDatabaseCount('game_sync_runs', 2);
        $connection->table('game_sync_checkpoints')->update(['last_run_id' => $realRun]);

        $this->artisan('game:demo:online', ['--clear' => true])->assertSuccessful();
        $this->artisan('game:demo:online', ['--clear' => true])->assertSuccessful();
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_character_skills', 0);
        $this->assertDatabaseCount('game_online_characters', 1);
        $this->assertDatabaseCount('game_sync_runs', 1);
        $this->assertDatabaseHas('game_sync_checkpoints', ['last_run_id' => $realRun]);
    }

    public function test_fixtures_appear_in_all_standard_skill_rankings(): void
    {
        $this->artisan('game:demo:online', ['--count' => '3'])->assertSuccessful();
        $rankings = app(ListPublicCharacterHighscores::class);

        foreach (['magic_level', 'fist', 'club', 'sword', 'axe', 'distance', 'shielding', 'fishing'] as $key) {
            $ranking = $rankings->list('primary', null, 50, 1, $key);
            $this->assertSame(3, $ranking->total());
            $this->assertCount(3, $ranking->pluck('score')->unique());
        }
    }

    public function test_fixtures_use_custom_profile_skill_keys(): void
    {
        config()->set('game-driver.profile', 'custom-demo');
        config()->set('game-vocations.profiles.custom-demo', [
            'catalog_path' => __DIR__.'/../Support/GameDriver/demo-vocations.xml',
        ]);
        app(TfsProfileRegistry::class)->register(
            'custom-demo',
            fn () => app(NekiroTfsProfileFactory::class)->create('custom-demo'),
            [new HighscoreCategoryData('level', 'Level'), new HighscoreCategoryData('alchemy', 'Alchemy')],
        );

        $this->artisan('game:demo:online', ['--count' => '2'])->assertSuccessful();
        $this->assertDatabaseCount('game_character_skills', 2);
        $ranking = app(ListPublicCharacterHighscores::class)->list('primary', null, 50, 1, 'alchemy');
        $this->assertSame([14, 7], $ranking->pluck('score')->all());
    }

    public function test_demo_vocations_use_the_same_groups_as_imported_characters(): void
    {
        $this->artisan('game:demo:online', ['--count' => '4'])->assertSuccessful();
        $this->assertDatabaseHas('game_characters', [
            'vocation_key' => '20', 'vocation_name' => 'Druid',
            'vocation_group_key' => '12', 'vocation_group_name' => 'Druid',
        ]);
        $this->assertDatabaseHas('game_characters', [
            'vocation_key' => '31', 'vocation_name' => 'Elder Druid',
            'vocation_group_key' => '12', 'vocation_group_name' => 'Druid',
        ]);
        $characters = DB::connection('app')->table('game_characters');
        $imported = (array) (clone $characters)->where('vocation_key', '12')->first();
        unset($imported['id']);
        $characters->insert(array_replace($imported, [
            'external_character_id' => '123', 'external_account_id' => '42',
            'name' => 'Imported Druid', 'name_normalized' => 'imported druid',
        ]));

        $this->artisan('game:demo:online', ['--count' => '4'])->assertSuccessful();
        $groups = app(ListPublicVocationGroups::class)->forWorld('primary');
        $this->assertSame(['Druid', 'None'], array_column($groups, 'name'));
        $ranking = app(ListPublicCharacterHighscores::class)->list('primary', '12', 50, 1, 'level');
        $this->assertSame(4, $ranking->total());
    }

    public function test_missing_catalog_preserves_existing_fixtures_and_does_not_block_cleanup(): void
    {
        $this->artisan('game:demo:online', ['--count' => '1'])->assertSuccessful();
        config()->set('game-vocations.profiles', []);
        $this->artisan('game:demo:online')->expectsOutputToContain('vocation XML is missing')->assertFailed();
        $this->assertDatabaseCount('game_characters', 1);
        $this->artisan('game:demo:online', ['--clear' => true])->assertSuccessful();
        $this->assertDatabaseCount('game_characters', 0);
    }

    public function test_clear_removes_the_demo_checkpoint_without_pretending_to_restore_source_freshness(): void
    {
        $this->artisan('game:demo:online', ['--count' => '1'])->assertSuccessful();
        $this->artisan('game:demo:online', ['--clear' => true])->assertSuccessful();
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_online_characters', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertNull(app(ReadPublicOnlineSnapshot::class)->list(50, 1)->observedAt);
    }

    public function test_both_actions_are_rejected_outside_local_and_invalid_counts_write_nothing(): void
    {
        foreach (['production', 'staging', 'testing'] as $environment) {
            config()->set('app.env', $environment);
            $this->artisan('game:demo:online')->expectsOutputToContain('only when APP_ENV is local')->assertFailed();
            $this->artisan('game:demo:online', ['--clear' => true])->assertFailed();
        }
        config()->set('app.env', 'local');
        foreach (['0', '-1', '1001', '1.5', 'abc'] as $count) {
            $this->artisan('game:demo:online', ['--count' => $count])->assertFailed();
        }
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_online_characters', 0);
    }

    public function test_busy_datasets_prevent_writes_and_release_other_acquired_locks(): void
    {
        foreach ([GameSyncDataset::Characters, GameSyncDataset::Online] as $dataset) {
            $lock = app(GameSyncLock::class)->acquire($dataset);
            $this->assertNotNull($lock);
            try {
                $this->artisan('game:demo:online')->expectsOutputToContain('synchronization is busy')->assertFailed();
            } finally {
                $lock->release();
            }
        }
        $this->assertDatabaseCount('game_characters', 0);
        $this->artisan('game:demo:online', ['--count' => '1'])->assertSuccessful();
    }
}
