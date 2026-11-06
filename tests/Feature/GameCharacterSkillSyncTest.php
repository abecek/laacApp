<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\Data\GameCharacterBatchData;
use App\Application\GameDriver\Data\GameCharacterData;
use App\Application\GameDriver\Data\GameCharacterSkillData;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\PreviewGameCharacters;
use App\Application\GameDriver\SynchronizeGameCharacters;
use App\Domain\GameDriver\GameSyncMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\GameDriver\FakeGameDriver;
use Tests\TestCase;

class GameCharacterSkillSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_replaces_skills_counts_skill_only_changes_and_preview_writes_nothing(): void
    {
        $this->register([new GameCharacterSkillData('sword', 0), new GameCharacterSkillData('fishing', 5, '0')]);
        $this->assertTrue(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        $this->assertDatabaseCount('game_character_skills', 2);
        $this->register([new GameCharacterSkillData('sword', 5, '1')]);
        $preview = app(PreviewGameCharacters::class)->preview(GameSyncMode::Bulk);
        $this->assertTrue($preview->successful());
        $this->assertSame(1, $preview->updated);
        $this->assertDatabaseCount('game_character_skills', 2);
        $this->register([new GameCharacterSkillData('sword', 5, '1')]);
        $result = app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);
        $this->assertTrue($result->successful());
        $this->assertSame(1, $result->updated);
        $this->assertDatabaseCount('game_character_skills', 1);
        $this->assertDatabaseHas('game_character_skills', ['skill_key' => 'sword', 'value' => 5, 'progress' => '1']);
        $this->register([new GameCharacterSkillData('sword', 5, '1')]);
        $this->assertSame(0, app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->updated);
        $this->register(null);
        $this->assertTrue(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        $this->assertDatabaseCount('game_character_skills', 1);
        $this->register([]);
        $this->assertTrue(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        $this->assertDatabaseCount('game_character_skills', 0);
    }

    public function test_publication_failure_rolls_back_character_skills_and_checkpoint_and_cleans_staging(): void
    {
        $this->register([new GameCharacterSkillData('sword', 10)]);
        $this->assertTrue(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        $checkpoint = DB::connection('app')->table('game_sync_checkpoints')->value('last_run_id');
        DB::connection('app')->unprepared(
            "CREATE TRIGGER reject_skill BEFORE INSERT ON game_character_skills BEGIN SELECT RAISE(FAIL, 'test'); END",
        );
        $this->register([new GameCharacterSkillData('sword', 99)]);
        try {
            $this->assertFalse(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        } finally {
            DB::connection('app')->unprepared('DROP TRIGGER reject_skill');
        }
        $this->assertDatabaseHas('game_character_skills', ['skill_key' => 'sword', 'value' => 10]);
        $this->assertSame($checkpoint, DB::connection('app')->table('game_sync_checkpoints')->value('last_run_id'));
        $this->assertDatabaseCount('game_character_sync_staging_rows', 0);
    }

    public function test_invalid_or_duplicate_skills_fail_real_sync_and_dry_run_without_publication(): void
    {
        foreach ([
            [new GameCharacterSkillData('sword', -1)],
            [new GameCharacterSkillData('sword', 10), new GameCharacterSkillData('sword', 5)],
            [new GameCharacterSkillData('level', 10)],
            [new GameCharacterSkillData('sword', 10, '1.5')],
        ] as $skills) {
            $this->register($skills);
            $this->assertFalse(app(PreviewGameCharacters::class)->preview(GameSyncMode::Bulk)->successful());
            $this->register($skills);
            $this->assertFalse(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        }
        $this->assertDatabaseCount('game_characters', 0);
        $this->assertDatabaseCount('game_character_skills', 0);
        $this->assertDatabaseCount('game_character_sync_staging_rows', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
    }

    private function register(?array $skills): void
    {
        $driver = new FakeGameDriver;
        $driver->bulkBatches = [new GameCharacterBatchData([
            new GameCharacterData('1', '1', 'Alpha', 10, '100', '0', 'male', true, skills: $skills),
        ], null, true)];
        if (! app(GameDriverRegistry::class)->has('fake')) {
            app(GameDriverRegistry::class)->register('fake', fn () => $this->app->make('skill-test-driver'));
        }
        $this->app->instance('skill-test-driver', $driver);
        config()->set('game-driver.driver', 'fake');
        config()->set('game-driver.profile', 'fake-v1');
        config()->set('game-driver.server_key', 'primary');
    }
}
