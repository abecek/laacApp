<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\PreviewGameCharacters;
use App\Domain\GameDriver\GameSyncMode;
use App\Models\GameDriver\GameCharacter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GameDriver\FakeGameDriver;
use Tests\TestCase;

class GameCharacterDryRunCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_predicted_changes_without_persisting_sync_state(): void
    {
        GameCharacter::query()->create($this->persistedCharacter('1', '100', 'Old Name'));
        GameCharacter::query()->create($this->persistedCharacter('2', '200', 'Missing Knight'));
        $this->registerDriver([
            new GameCharacterBatchData([
                $this->character('1', '100', 'New Name'),
                $this->character('3', '300', 'New Knight'),
            ], null, true),
        ]);

        $this->artisan('game:sync:characters', ['--mode' => 'bulk', '--dry-run' => true])
            ->expectsOutputToContain('Dry run completed; no changes were published.')
            ->expectsOutputToContain('dry run')
            ->assertSuccessful();

        $this->assertSame('Old Name', GameCharacter::query()->where('external_character_id', '1')->sole()->name);
        $this->assertNull(GameCharacter::query()->where('external_character_id', '2')->sole()->source_missing_at);
        $this->assertDatabaseMissing('game_characters', ['external_character_id' => '3']);
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertDatabaseCount('game_character_sync_staging_rows', 0);
    }

    public function test_dry_run_predicts_created_updated_and_newly_missing_counters(): void
    {
        GameCharacter::query()->create($this->persistedCharacter('1', '100', 'Old Name'));
        GameCharacter::query()->create($this->persistedCharacter('2', '200', 'Missing Knight'));
        $this->registerDriver([
            new GameCharacterBatchData([
                $this->character('1', '100', 'New Name'),
                $this->character('3', '300', 'New Knight'),
            ], null, true),
        ]);

        $result = $this->app->make(PreviewGameCharacters::class)->preview(GameSyncMode::Bulk);

        $this->assertTrue($result->successful());
        $this->assertNull($result->runId);
        $this->assertSame(2, $result->read);
        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertSame(1, $result->missing);
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertDatabaseCount('game_character_sync_staging_rows', 0);
    }

    /** @param list<GameCharacterBatchData> $batches */
    private function registerDriver(array $batches): void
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
    }

    private function character(string $id, string $accountId, string $name): GameCharacterData
    {
        return new GameCharacterData($id, $accountId, $name, 10, '1000', '1', '1', true);
    }

    /** @return array<string, mixed> */
    private function persistedCharacter(string $id, string $accountId, string $name): array
    {
        return [
            'server_key' => 'primary',
            'driver_key' => 'fake',
            'driver_profile' => 'fake-v1',
            'external_character_id' => $id,
            'external_account_id' => $accountId,
            'name' => $name,
            'name_normalized' => mb_strtolower($name),
            'level' => 10,
            'experience' => '1000',
            'vocation_key' => '1',
            'vocation_group_key' => null,
            'vocation_group_name' => null,
            'sex_key' => '1',
            'visible' => true,
        ];
    }
}
