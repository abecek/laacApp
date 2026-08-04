<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameOnlineBatchData;
use App\Application\GameDriver\Data\GameOnlineCharacterData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\SynchronizeGameCharacters;
use App\Application\GameDriver\SynchronizeGameOnlineSnapshot;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameDriver\GameSyncCheckpoint;
use App\Models\GameDriver\GameSyncRun;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GameDriver\FakeGameDriver;
use Tests\Support\GameDriver\RecordingGameCharacterProjectionWriter;
use Tests\Support\GameDriver\RecordingGameOnlineProjectionWriter;
use Tests\TestCase;

class GameDriverSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_reads_batches_and_completes_projection_before_checkpointing(): void
    {
        $driver = $this->fakeDriver();
        $driver->bulkBatches = [
            new GameCharacterBatchData([$this->character('1')], new GameSyncCursorData('1'), false),
            new GameCharacterBatchData([$this->character('2')], null, true),
        ];
        $projection = new RecordingGameCharacterProjectionWriter;
        $projection->missing = 3;
        $this->bindCharacterFlow($driver, $projection);

        $result = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertSame(GameSyncStatus::Completed, $result->status);
        $this->assertSame(2, $result->read);
        $this->assertSame(2, $result->created);
        $this->assertSame(3, $result->missing);
        $this->assertSame(['begin', 'write:1', 'write:1', 'complete'], $projection->events);
        $this->assertDatabaseHas('game_sync_runs', [
            'id' => $result->runId,
            'status' => GameSyncStatus::Completed->value,
            'items_read' => 2,
        ]);
        $this->assertDatabaseHas('game_sync_checkpoints', [
            'server_key' => 'primary',
            'dataset' => 'characters',
            'last_run_id' => $result->runId,
        ]);
    }

    public function test_failed_bulk_aborts_projection_and_does_not_advance_checkpoint(): void
    {
        $driver = $this->fakeDriver();
        $driver->bulkBatches = [
            new GameCharacterBatchData([$this->character('1')], new GameSyncCursorData('1'), false),
        ];
        $driver->failBulkCall = 2;
        $projection = new RecordingGameCharacterProjectionWriter;
        $this->bindCharacterFlow($driver, $projection);

        $result = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertSame(GameSyncStatus::Failed, $result->status);
        $this->assertSame(GameDriverFailureCategory::SourceUnavailable, $result->failureCategory);
        $this->assertSame(['begin', 'write:1', 'abort'], $projection->events);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertSame(GameSyncStatus::Failed, GameSyncRun::query()->sole()->status);
    }

    public function test_delta_starts_from_published_checkpoint_and_advances_it_after_success(): void
    {
        $driver = $this->fakeDriver();
        $driver->deltaBatches = [
            new GameCharacterBatchData([$this->character('2')], new GameSyncCursorData('cursor-2'), true),
        ];
        $projection = new RecordingGameCharacterProjectionWriter;
        $this->bindCharacterFlow($driver, $projection);
        GameSyncCheckpoint::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'fake',
            'driver_profile' => 'fake-v1',
            'dataset' => 'characters',
            'cursor' => 'cursor-1',
            'last_run_id' => 100,
            'last_successful_sync_at' => now(),
        ]);

        $result = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Delta);

        $this->assertTrue($result->successful());
        $this->assertSame(['cursor-1'], $driver->receivedDeltaCursors);
        $this->assertSame('cursor-2', GameSyncCheckpoint::query()->sole()->cursor);
    }

    public function test_online_snapshot_is_published_only_after_all_batches_are_written(): void
    {
        $driver = $this->fakeDriver();
        $driver->onlineBatches = [
            new GameOnlineBatchData([$this->onlineCharacter('1')], new GameSyncCursorData('1'), false),
            new GameOnlineBatchData([$this->onlineCharacter('2')], null, true),
        ];
        $projection = new RecordingGameOnlineProjectionWriter;
        $this->bindOnlineFlow($driver, $projection);

        $result = $this->app->make(SynchronizeGameOnlineSnapshot::class)->synchronize();

        $this->assertTrue($result->successful());
        $this->assertSame(['begin', 'write:1', 'write:1', 'publish'], $projection->events);
        $this->assertDatabaseHas('game_sync_checkpoints', [
            'server_key' => 'primary',
            'dataset' => 'online',
            'last_run_id' => $result->runId,
        ]);
    }

    public function test_delta_rejects_a_checkpoint_from_another_driver_profile(): void
    {
        $driver = $this->fakeDriver();
        $projection = new RecordingGameCharacterProjectionWriter;
        $this->bindCharacterFlow($driver, $projection);
        GameSyncCheckpoint::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'fake',
            'driver_profile' => 'different-profile',
            'dataset' => 'characters',
            'cursor' => 'incompatible-cursor',
            'last_run_id' => 100,
            'last_successful_sync_at' => now(),
        ]);

        $result = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Delta);

        $this->assertSame(GameDriverFailureCategory::CheckpointIncompatible, $result->failureCategory);
        $this->assertSame([], $driver->receivedDeltaCursors);
        $this->assertDatabaseCount('game_sync_runs', 0);
    }

    public function test_disabled_driver_fails_without_creating_a_run(): void
    {
        config()->set('game-driver.driver', 'null');

        $result = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertSame(GameDriverFailureCategory::DriverDisabled, $result->failureCategory);
        $this->assertDatabaseCount('game_sync_runs', 0);
    }

    private function fakeDriver(): FakeGameDriver
    {
        config()->set('game-driver.driver', 'fake');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');

        return new FakeGameDriver;
    }

    private function bindCharacterFlow(
        FakeGameDriver $driver,
        RecordingGameCharacterProjectionWriter $projection,
    ): void {
        $this->registerDriver($driver);
        $this->app->instance(GameCharacterProjectionWriterInterface::class, $projection);
    }

    private function bindOnlineFlow(
        FakeGameDriver $driver,
        RecordingGameOnlineProjectionWriter $projection,
    ): void {
        $this->registerDriver($driver);
        $this->app->instance(GameOnlineProjectionWriterInterface::class, $projection);
    }

    private function registerDriver(FakeGameDriver $driver): void
    {
        $this->app->make(GameDriverRegistry::class)->register(
            'fake',
            static fn (string $profile): FakeGameDriver => $driver,
        );
    }

    private function character(string $id): GameCharacterData
    {
        return new GameCharacterData(
            externalCharacterId: $id,
            externalAccountId: 'account-'.$id,
            name: 'Character '.$id,
            level: 10,
            experience: '1000',
            vocationKey: '1',
            sexKey: '1',
            visible: true,
        );
    }

    private function onlineCharacter(string $id): GameOnlineCharacterData
    {
        return new GameOnlineCharacterData($this->character($id), new DateTimeImmutable('2026-08-04T00:00:00Z'));
    }
}
