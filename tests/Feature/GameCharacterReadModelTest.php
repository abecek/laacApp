<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\SynchronizeGameCharacters;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncMode;
use App\Models\GameAccount\GameAccountReconstruction;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameDriver\GameSyncCheckpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GameDriver\FakeGameDriver;
use Tests\TestCase;

class GameCharacterReadModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_sync_keeps_characters_independent_of_account_reconstruction_state(): void
    {
        $this->reconstruction('200', GameAccountReconstructionStatus::Ready, false);
        $this->reconstruction('300', GameAccountReconstructionStatus::Excluded, true);
        $driver = $this->driver([
            new GameCharacterBatchData([
                $this->character('1', '100', 'Unlinked Knight'),
                $this->character('2', '200', 'Pending Knight'),
                $this->character('3', '300', 'Privileged Knight'),
            ], null, true),
        ]);

        $result = $this->synchronize();

        $this->assertTrue($result->successful());
        $this->assertSame(3, $result->created);
        $this->assertDatabaseCount('game_characters', 3);
        $this->assertSame(
            ['100', '200', '300'],
            GameCharacter::query()->orderBy('external_character_id')->pluck('external_account_id')->all(),
        );
    }

    public function test_repeated_bulk_sync_updates_reappears_and_marks_only_absent_server_rows_missing(): void
    {
        GameCharacter::query()->create($this->persistedCharacter('secondary', '90', '900', 'Other Server'));
        $driver = $this->driver([
            new GameCharacterBatchData([
                $this->character('1', '100', 'First Name'),
                $this->character('2', '200', 'Second Name'),
            ], null, true),
            new GameCharacterBatchData([
                $this->character('1', '100', 'Renamed Knight', level: 42),
                $this->character('3', '300', 'Third Name'),
            ], null, true),
            new GameCharacterBatchData([
                $this->character('1', '100', 'Renamed Knight', level: 42),
                $this->character('2', '200', 'Second Name'),
                $this->character('3', '300', 'Third Name'),
            ], null, true),
        ]);

        $first = $this->synchronize();
        $second = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertTrue($first->successful());
        $this->assertTrue($second->successful());
        $this->assertSame(1, $second->created);
        $this->assertSame(1, $second->updated);
        $this->assertSame(1, $second->missing);
        $this->assertDatabaseHas('game_characters', [
            'server_key' => 'primary',
            'external_character_id' => '1',
            'name' => 'Renamed Knight',
            'level' => 42,
            'source_missing_at' => null,
        ]);
        $this->assertNotNull(GameCharacter::query()
            ->where('server_key', 'primary')
            ->where('external_character_id', '2')
            ->sole()
            ->source_missing_at);
        $this->assertNull(GameCharacter::query()
            ->where('server_key', 'secondary')
            ->where('external_character_id', '90')
            ->sole()
            ->source_missing_at);

        $third = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertTrue($third->successful());
        $this->assertNull(GameCharacter::query()
            ->where('server_key', 'primary')
            ->where('external_character_id', '2')
            ->sole()
            ->source_missing_at);
    }

    public function test_failed_bulk_keeps_published_rows_and_checkpoint_and_clears_its_staging_rows(): void
    {
        $driver = $this->driver([
            new GameCharacterBatchData([$this->character('1', '100', 'Published Name')], null, true),
            new GameCharacterBatchData(
                [$this->character('1', '100', 'Unpublished Name')],
                new GameSyncCursorData('1'),
                false,
            ),
        ]);
        $first = $this->synchronize();
        $driver->failBulkCall = 3;

        $failed = $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertFalse($failed->successful());
        $this->assertSame('Published Name', GameCharacter::query()->sole()->name);
        $this->assertSame($first->runId, GameSyncCheckpoint::query()->sole()->last_run_id);
        $this->assertDatabaseMissing('game_character_sync_staging_rows', ['sync_run_id' => $failed->runId]);
    }

    public function test_invalid_character_data_fails_before_staging_or_checkpoint_publication(): void
    {
        $this->driver([
            new GameCharacterBatchData([
                new GameCharacterData('1', '', "Invalid\nName", -1, '-10', '', '', true),
            ], null, true),
        ]);

        $result = $this->synchronize();

        $this->assertSame(GameDriverFailureCategory::DriverApiIncompatible, $result->failureCategory);
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_character_sync_staging_rows', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
    }

    public function test_character_repeated_across_batches_is_rejected_and_unpublished(): void
    {
        $this->driver([
            new GameCharacterBatchData(
                [$this->character('1', '100', 'Duplicate Knight')],
                new GameSyncCursorData('1'),
                false,
            ),
            new GameCharacterBatchData([$this->character('1', '100', 'Duplicate Knight')], null, true),
        ]);

        $result = $this->synchronize();

        $this->assertSame(GameDriverFailureCategory::DriverApiIncompatible, $result->failureCategory);
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_character_sync_staging_rows', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
    }

    /** @param list<GameCharacterBatchData> $batches */
    private function driver(array $batches): FakeGameDriver
    {
        config()->set('game-driver.driver', 'fake');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');
        $driver = new FakeGameDriver;
        $driver->bulkBatches = $batches;
        $this->app->make(GameDriverRegistry::class)->register(
            'fake',
            static fn (string $profile): FakeGameDriver => $driver,
        );

        return $driver;
    }

    private function synchronize(): GameSyncResultData
    {
        return $this->app->make(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);
    }

    private function character(
        string $id,
        string $accountId,
        string $name,
        int $level = 10,
    ): GameCharacterData {
        return new GameCharacterData(
            externalCharacterId: $id,
            externalAccountId: $accountId,
            name: $name,
            level: $level,
            experience: '1000',
            vocationKey: '1',
            sexKey: '1',
            visible: true,
            vocationName: 'Knight',
            vocationGroupKey: '1',
            vocationGroupName: 'Knight',
        );
    }

    /** @return array<string, mixed> */
    private function persistedCharacter(string $server, string $id, string $accountId, string $name): array
    {
        return [
            'server_key' => $server,
            'driver_key' => 'fake',
            'driver_profile' => 'fake-v1',
            'external_character_id' => $id,
            'external_account_id' => $accountId,
            'name' => $name,
            'name_normalized' => mb_strtolower($name),
            'level' => 10,
            'experience' => '1000',
            'vocation_key' => '1',
            'vocation_name' => 'Knight',
            'vocation_group_key' => '1',
            'vocation_group_name' => 'Knight',
            'sex_key' => '1',
            'visible' => true,
        ];
    }

    private function reconstruction(
        string $accountId,
        GameAccountReconstructionStatus $status,
        bool $privileged,
    ): void {
        GameAccountReconstruction::query()->create([
            'server_key' => 'primary',
            'driver_key' => 'tfs',
            'driver_profile' => 'nekiro-1.5-8.6',
            'external_account_id' => $accountId,
            'account_name' => 'Account '.$accountId,
            'account_name_normalized' => 'account '.$accountId,
            'email' => null,
            'email_normalized' => null,
            'privileged' => $privileged,
            'status' => $status,
            'imported_at' => now(),
            'last_imported_at' => now(),
        ]);
    }
}
