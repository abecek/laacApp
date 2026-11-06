<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameOnlineCharacterData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\SynchronizeGameOnlineSnapshot;
use App\Domain\GameDriver\GameSyncDataset;
use App\Models\GameDriver\GameCharacter;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\Expectation;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameDriver;
use Tests\TestCase;

class GameOnlineSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_log_failure_does_not_turn_committed_publication_into_failure(): void
    {
        $this->driver([new GameOnlineBatchData([$this->online('1')], null, true)]);
        $channel = Mockery::mock(LoggerInterface::class);
        /** @var Expectation $info */
        $info = $channel->shouldReceive('info');
        $info->andReturnUsing(function ($message, $context): void {
            if ($context['event'] === 'game_sync.completed') {
                throw new RuntimeException('Logger unavailable');
            }
        });
        $logs = Mockery::mock(LogManager::class);
        /** @var Expectation $logChannel */
        $logChannel = $logs->shouldReceive('channel');
        $logChannel->with('game_sync_operations')->andReturn($channel);
        $this->app->instance(LogManager::class, $logs);

        $result = app(SynchronizeGameOnlineSnapshot::class)->synchronize();

        $this->assertTrue($result->successful());
        $this->assertDatabaseHas('game_sync_runs', ['id' => $result->runId, 'status' => 'completed']);
        $this->assertDatabaseHas('game_online_characters', ['external_character_id' => '1']);
        $this->assertDatabaseHas('game_sync_checkpoints', ['dataset' => 'online', 'last_run_id' => $result->runId]);
    }

    public function test_failed_second_batch_preserves_previous_snapshot_and_checkpoint(): void
    {
        $driver = $this->driver([new GameOnlineBatchData([$this->online('2')], new GameSyncCursorData('2'), false)]);
        $driver->failOnlineCall = 2;
        $this->previousSnapshot();

        $result = app(SynchronizeGameOnlineSnapshot::class)->synchronize();

        $this->assertFalse($result->successful());
        $this->assertDatabaseHas('game_online_characters', ['external_character_id' => 'old']);
        $this->assertDatabaseMissing('game_online_characters', ['external_character_id' => '2']);
        $this->assertDatabaseCount('game_online_sync_staging_rows', 0);
        $this->assertDatabaseHas('game_sync_checkpoints', ['dataset' => 'online', 'last_run_id' => 999]);
        $this->assertDatabaseCount('game_online_samples', 0);
    }

    public function test_success_records_only_the_public_count_and_prunes_expired_samples(): void
    {
        $this->driver([
            new GameOnlineBatchData([$this->online('1'), $this->online('2'), $this->online('3')], null, true),
        ]);
        foreach (['1' => true, '2' => false] as $id => $visible) {
            GameCharacter::query()->create([
                'server_key' => 'primary', 'driver_key' => 'fake', 'driver_profile' => 'fake-v1',
                'external_character_id' => (string) $id, 'external_account_id' => 'account',
                'name' => 'Character '.$id, 'name_normalized' => 'character '.$id, 'level' => 10,
                'experience' => '100', 'vocation_key' => '0', 'sex_key' => 'male', 'visible' => $visible,
                'privileged' => false,
            ]);
        }
        DB::connection('app')->table('game_online_samples')->insert([
            'sync_run_id' => 999, 'server_key' => 'primary', 'driver_key' => 'fake', 'driver_profile' => 'fake-v1',
            'observed_at' => now('UTC')->subDays(31), 'player_count' => 5,
        ]);

        $result = app(SynchronizeGameOnlineSnapshot::class)->synchronize();

        $this->assertTrue($result->successful());
        $this->assertDatabaseCount('game_online_samples', 1);
        $this->assertDatabaseHas('game_online_samples', ['sync_run_id' => $result->runId, 'player_count' => 1]);
    }

    public function test_successful_empty_snapshot_clears_previous_rows_and_advances_checkpoint(): void
    {
        $this->driver([new GameOnlineBatchData([], null, true)]);
        $this->previousSnapshot();

        $result = app(SynchronizeGameOnlineSnapshot::class)->synchronize();

        $this->assertTrue($result->successful());
        $this->assertSame(1, $result->missing);
        $this->assertDatabaseCount('game_online_characters', 0);
        $this->assertDatabaseHas('game_sync_checkpoints', ['last_run_id' => $result->runId, 'dataset' => 'online']);
        $this->assertDatabaseHas('game_online_samples', ['sync_run_id' => $result->runId, 'player_count' => 0]);
    }

    public function test_duplicate_across_batches_rejects_publication(): void
    {
        $this->driver([
            new GameOnlineBatchData([$this->online('1')], new GameSyncCursorData('1'), false),
            new GameOnlineBatchData([$this->online('1')], null, true),
        ]);
        $this->previousSnapshot();

        $this->assertFalse(app(SynchronizeGameOnlineSnapshot::class)->synchronize()->successful());
        $this->assertDatabaseHas('game_online_characters', ['external_character_id' => 'old']);
        $this->assertDatabaseCount('game_online_sync_staging_rows', 0);
    }

    public function test_dry_run_validates_source_without_writing_projection_or_run(): void
    {
        $this->driver([new GameOnlineBatchData([$this->online('1')], null, true)]);

        $this->artisan('game:sync:online --dry-run')->assertSuccessful();

        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertDatabaseCount('game_online_characters', 0);
        $this->assertDatabaseCount('game_online_sync_staging_rows', 0);
        $this->assertDatabaseCount('game_online_samples', 0);
    }

    public function test_checkpoint_write_failure_rolls_back_publication_and_cleans_staging(): void
    {
        $this->driver([new GameOnlineBatchData([$this->online('new')], null, true)]);
        $this->previousSnapshot();
        DB::connection('app')->statement("CREATE TEMP TRIGGER fail_online_checkpoint BEFORE UPDATE ON
            game_sync_checkpoints BEGIN SELECT RAISE(ABORT, 'checkpoint unavailable'); END");

        try {
            $result = app(SynchronizeGameOnlineSnapshot::class)->synchronize();
        } finally {
            DB::connection('app')->statement('DROP TRIGGER fail_online_checkpoint');
        }

        $this->assertFalse($result->successful());
        $this->assertDatabaseHas('game_online_characters', ['external_character_id' => 'old']);
        $this->assertDatabaseMissing('game_online_characters', ['external_character_id' => 'new']);
        $this->assertDatabaseCount('game_online_sync_staging_rows', 0);
        $this->assertDatabaseHas('game_sync_checkpoints', ['last_run_id' => 999]);
        $this->assertDatabaseCount('game_online_samples', 0);
    }

    public function test_existing_lock_blocks_both_real_and_dry_run_without_starting_a_run(): void
    {
        $this->driver([]);
        $lock = app(GameSyncLock::class)->acquire(GameSyncDataset::Online);
        $this->assertNotNull($lock);
        try {
            $this->assertFalse(app(SynchronizeGameOnlineSnapshot::class)->synchronize()->successful());
            $this->assertFalse(app(SynchronizeGameOnlineSnapshot::class)->synchronize(true)->successful());
        } finally {
            $lock->release();
        }
        $this->assertDatabaseCount('game_sync_runs', 0);
    }

    public function test_repeated_cursor_fails_dry_run_without_writing_any_state(): void
    {
        $this->driver([
            new GameOnlineBatchData([$this->online('1')], new GameSyncCursorData('a'), false),
            new GameOnlineBatchData([$this->online('2')], new GameSyncCursorData('b'), false),
            new GameOnlineBatchData([$this->online('3')], new GameSyncCursorData('a'), false),
        ]);
        $this->assertFalse(app(SynchronizeGameOnlineSnapshot::class)->synchronize(true)->successful());
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
    }

    /** @param list<GameOnlineBatchData> $batches */
    private function driver(array $batches): FakeGameDriver
    {
        config()->set('game-driver.driver', 'fake');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');
        $driver = new FakeGameDriver;
        $driver->onlineBatches = $batches;
        app(GameDriverRegistry::class)->register('fake', static fn (string $profile) => $driver);

        return $driver;
    }

    private function online(string $id): GameOnlineCharacterData
    {
        return new GameOnlineCharacterData(
            new GameCharacterData($id, 'account', 'Character '.$id, 10, '100', '0', 'male', true),
            new DateTimeImmutable('now'),
        );
    }

    private function previousSnapshot(): void
    {
        DB::connection('app')->table('game_online_characters')->insert([
            'server_key' => 'primary', 'external_character_id' => 'old', 'observed_at' => now(),
            'visible' => true, 'privileged' => false, 'last_sync_run_id' => 999,
        ]);
        DB::connection('app')->table('game_sync_checkpoints')->insert([
            'server_key' => 'primary', 'dataset' => 'online', 'driver_key' => 'fake',
            'driver_profile' => 'fake-v1', 'last_run_id' => 999, 'last_successful_sync_at' => now(),
        ]);
    }
}
