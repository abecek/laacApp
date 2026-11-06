<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\ReadPublicOnlineSnapshot;
use App\Application\GameDriver\GameSyncLock;
use App\Domain\GameDriver\GameSyncDataset;
use App\Livewire\Public\GameCharacter\CharacterOnline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertDatabaseCount('game_online_characters', 27);
        $this->assertDatabaseCount('game_sync_runs', 2);
        $connection->table('game_sync_checkpoints')->update(['last_run_id' => $realRun]);

        $this->artisan('game:demo:online', ['--clear' => true])->assertSuccessful();
        $this->artisan('game:demo:online', ['--clear' => true])->assertSuccessful();
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_online_characters', 1);
        $this->assertDatabaseCount('game_sync_runs', 1);
        $this->assertDatabaseHas('game_sync_checkpoints', ['last_run_id' => $realRun]);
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
