<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Deaths\ReadPublicCharacterDeaths;
use App\Application\GameDriver\GameSyncLock;
use App\Domain\GameDriver\GameSyncDataset;
use App\Livewire\Public\GameCharacter\CharacterDeaths;
use App\Models\GameDriver\GameCharacter;
use Database\Seeders\SeoPageSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\GameDriver\NekiroDeathSchemaFixture;
use Tests\TestCase;

class GameCharacterDeathsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        config()->set('game-driver.server_key', 'primary');
        config()->set('game-vocations.profiles', []);
        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
        ]);
        config()->set('database.connections.game', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        DB::purge('game');
        NekiroDeathSchemaFixture::create(DB::connection('game'));
    }

    protected function tearDown(): void
    {
        DB::purge('game');
        parent::tearDown();
    }

    public function test_overlapping_windows_keep_distinct_source_rows_and_old_profile_history(): void
    {
        config()->set('game-deaths.snapshot_limit', 2);
        $this->character('13', 'Victim');
        $this->character('12', 'Other');
        $this->death(13, 1760050111, 'Beholder', level: 36);
        $this->death(12, 1745362483, 'Ashmunrah', level: 95);
        $this->death(13, 1733096957, 'Carniphila', level: 19);
        $this->death(13, 1733096594, 'Carniphila', level: 19);
        $this->death(13, 1733096594, 'Carniphila', level: 19);
        $this->artisan('game:sync:deaths')->assertSuccessful();

        $history = app(ReadPublicCharacterDeaths::class);
        $page = $history->page(1);
        $this->assertNotNull($page);
        $this->assertSame(['Beholder', 'Ashmunrah'], $page->pluck('killerName')->all());
        $this->assertSame(['Beholder', 'Carniphila', 'Carniphila', 'Carniphila'], array_column(
            $history->forCharacter('13') ?? [],
            'killerName',
        ));
        $this->assertDatabaseCount('game_character_deaths', 5);
        $this->assertDatabaseCount('game_character_death_sync_staging_rows', 0);
        $this->assertDatabaseHas('game_sync_checkpoints', ['dataset' => 'deaths', 'cursor' => null]);
        config()->set('game-deaths.profile_limit', 1);
        $this->assertCount(1, $history->forCharacter('13') ?? []);
    }

    public function test_public_views_are_local_and_hide_private_unknown_and_ambiguous_participants(): void
    {
        $this->seed(SeoPageSeeder::class);
        $this->character('13', 'Victim');
        $this->character('20', 'Public Killer');
        $this->character('21', 'Hidden Killer', ['visible' => false]);
        $this->character('22', 'Staff Victim', ['privileged' => true]);
        $this->character('23', 'Ambiguous Killer');
        $this->character('24', 'Ambiguous Killer', ['visible' => false]);

        $this->death(13, 1733096594, 'Public Killer', player: 1);
        $this->death(13, 1733096595, 'Hidden Killer', player: 1);
        $this->death(13, 1733096596, 'Missing Killer', player: 1);
        $this->death(13, 1733096597, 'Ambiguous Killer', player: 1);
        $this->death(13, 1733096598, '<script>monster</script>');
        $this->death(13, 1733096599, 'field item');
        $this->death(13, 1733096600, '');
        $this->death(22, 1733096599, 'Hidden event');
        $this->death(99, 1733096600, 'Unimported event');
        $this->artisan('game:sync:deaths')->assertSuccessful();

        config()->set('database.connections.game', ['driver' => 'invalid']);
        DB::purge('game');
        DB::listen(fn ($query) => $this->assertSame('app', $query->connectionName));

        foreach (['/characters/deaths', '/characters/Victim'] as $path) {
            $this->get($path)->assertOk()->assertSee('Public Killer')->assertSee('Player')
                ->assertSee('href="https://laac.test/characters/Public%20Killer"', false)
                ->assertSee('class="laac-badge laac-death-cause--player">Player', false)
                ->assertSee('class="laac-badge laac-death-cause--monster">Monster', false)
                ->assertSee('items-center justify-start gap-2 text-left wrap-anywhere', false)
                ->assertDontSee('justify-end text-right', false)
                ->assertSee('Monster')->assertSee('Environment')->assertSee('Field effect')
                ->assertSee('Unknown cause')->assertDontSee('field item')->assertDontSee('Hidden Killer');
        }
        $this->get('/characters/deaths')->assertOk()->assertSee('<script>monster</script>')
            ->assertDontSee('<script>monster</script>', false)->assertDontSee('Hidden Killer')
            ->assertDontSee('Missing Killer')->assertDontSee('Ambiguous Killer')->assertDontSee('Staff Victim')
            ->assertDontSee('Hidden event')->assertDontSee('Unimported event');
        $this->get('/pl/characters/deaths')->assertOk()->assertSee('Ostatnie zgony')->assertSee('Potwór')
            ->assertSee('Środowisko')->assertSee('href="https://laac.test/pl/characters/Public%20Killer"', false);
        $this->get('/br/characters/deaths?page=2')->assertOk()->assertSee('Mortes recentes')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_default_profile_limit_and_global_pagination_are_independent(): void
    {
        $this->character('13', 'Victim');
        $this->character('12', 'Other');
        foreach (range(1, 51) as $number) {
            $this->death(13, 1733096500 + $number, sprintf('Monster %02d', $number));
        }
        $this->death(12, 1733096400, 'Older Monster');
        $this->artisan('game:sync:deaths')->assertSuccessful();
        $history = app(ReadPublicCharacterDeaths::class);
        $this->assertCount(8, $history->forCharacter('13') ?? []);
        $this->assertCount(1, $history->forCharacter('12') ?? []);
        Livewire::test(CharacterDeaths::class)->assertSee('Monster 51')->assertDontSee('Older Monster')
            ->call('gotoPage', 2)->assertSee('Older Monster')->assertDontSee('Monster 51');

        config()->set('game-deaths.snapshot_limit', 1);
        $this->artisan('game:sync:deaths')->assertSuccessful();
        $this->assertDatabaseCount('game_character_deaths', 21);
        $this->assertCount(1, $history->forCharacter('12') ?? []);
    }

    public function test_dry_run_and_failed_publication_do_not_replace_a_successful_snapshot(): void
    {
        $this->death(13, 1733096594, 'Carniphila');
        $this->artisan('game:sync:deaths', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertDatabaseCount('game_character_deaths', 0);
        $this->assertDatabaseCount('game_character_death_sync_staging_rows', 0);

        $this->artisan('game:sync:deaths')->assertSuccessful();
        $connection = DB::connection('app');
        $checkpoint = $connection->table('game_sync_checkpoints')->value('last_run_id');
        $this->death(13, 1733096957, 'Beholder');
        $connection->unprepared(
            "CREATE TRIGGER reject_death BEFORE INSERT ON game_character_deaths BEGIN SELECT RAISE(FAIL, 'test'); END",
        );
        try {
            $this->artisan('game:sync:deaths')->assertFailed();
        } finally {
            $connection->unprepared('DROP TRIGGER reject_death');
        }

        $this->assertDatabaseCount('game_character_deaths', 1);
        $this->assertDatabaseHas('game_character_deaths', ['killer_name' => 'Carniphila']);
        $this->assertDatabaseCount('game_character_death_sync_staging_rows', 0);
        $this->assertSame($checkpoint, $connection->table('game_sync_checkpoints')->value('last_run_id'));
        $this->assertDatabaseHas('game_sync_runs', ['dataset' => 'deaths', 'status' => 'failed']);
    }

    public function test_unavailable_empty_and_incompatible_history_are_distinct(): void
    {
        $this->character('13', 'Victim');
        $this->get('/characters/deaths')->assertOk()->assertSee('Death history is not available yet.');
        $this->death(13, 1733096594, 'Carniphila');
        $this->artisan('game:sync:deaths')->assertSuccessful();
        DB::connection('game')->table('player_deaths')->delete();
        $this->artisan('game:sync:deaths')->assertSuccessful();
        $this->assertDatabaseCount('game_character_deaths', 0);
        $this->get('/characters/deaths')->assertOk()->assertSee('No recent deaths.');
        $this->get('/characters/Victim')->assertOk()->assertSee('No recent deaths.');
        config()->set('game-driver.profile', 'tfs-1.6');
        $this->get('/characters/deaths')->assertOk()->assertSee('Death history is not available yet.');
        $this->artisan('game:sync:deaths')->assertFailed();
    }

    public function test_source_errors_and_lock_contention_keep_the_existing_publication(): void
    {
        $this->death(13, 1733096594, 'Carniphila');
        $this->artisan('game:sync:deaths')->assertSuccessful();
        $lock = app(GameSyncLock::class)->acquire(GameSyncDataset::Deaths);
        $this->assertNotNull($lock);
        try {
            $this->artisan('game:sync:deaths')->assertFailed();
            $this->assertDatabaseCount('game_sync_runs', 1);
        } finally {
            $lock->release();
        }
        $this->death(13, 0, 'Invalid time');
        $this->artisan('game:sync:deaths')->assertFailed();
        $this->assertDatabaseCount('game_character_deaths', 1);
        $this->assertDatabaseCount('game_character_death_sync_staging_rows', 0);
    }

    public function test_scheduler_registers_deaths_by_default_only_for_a_supporting_profile(): void
    {
        config()->set([
            'database.connections.game' => ['driver' => 'invalid'],
            'settings.deployment.GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED' => false,
            'settings.deployment.GAME_WORLD_ADVANCED_DEATHS_SYNC_SCHEDULE' => false,
        ]);
        DB::purge('game');
        $events = $this->deathSchedule();
        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);

        config()->set('game-driver.profile', 'tfs-1.6');
        $this->assertSame([], $this->deathSchedule());
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        config()->set('game-deaths.sync_enabled', false);
        $this->assertSame([], $this->deathSchedule());
    }

    /** Evaluate registration without executing any scheduled commands. */
    private function deathSchedule(): array
    {
        $this->app->forgetInstance(Schedule::class);
        $schedule = app(Schedule::class);

        return array_values(array_filter($schedule->events(), static function ($event): bool {
            return str_contains($event->command ?? '', 'game:sync:deaths');
        }));
    }

    private function character(string $id, string $name, array $overrides = []): void
    {
        GameCharacter::query()->create(array_replace([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => $id, 'external_account_id' => 'unlinked',
            'name' => $name, 'name_normalized' => strtolower($name),
            'level' => 100, 'experience' => '100', 'vocation_key' => '0',
            'sex_key' => 'male', 'visible' => true, 'privileged' => false,
        ], $overrides));
    }

    private function death(int $victim, int $time, string $killer, int $player = 0, int $level = 10): void
    {
        DB::connection('game')->table('player_deaths')->insert([
            'player_id' => $victim, 'time' => $time, 'level' => $level, 'killed_by' => $killer, 'is_player' => $player,
        ]);
    }
}
