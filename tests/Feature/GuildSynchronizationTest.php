<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameGuild\Data\GameGuildSnapshotData;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\War\GuildWarQueries;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildWar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GameDriver\FakeGuildDriver;
use Tests\TestCase;

class GuildSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    private FakeGuildDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set(['game-driver.driver' => 'guild-test', 'game-driver.profile' => 'test']);
        $this->driver = new FakeGuildDriver;
        app(GameDriverRegistry::class)->register('guild-test', fn () => $this->driver);
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [['external_id' => '1', 'name' => 'Knights',
            'leader_id' => '42', 'creationdata' => 1000]], 'ranks' => [['external_id' => '10', 'guild_id' => '1',
                'name' => 'Member', 'level' => 1]], 'memberships' => [['external_id' => '42', 'character_id' => '42',
                    'guild_id' => '1', 'rank_id' => '10', 'nick' => '']], 'invites' => []]);
    }

    public function test_sync_is_independent_of_disabled_frontend_modules_and_account_reconstruction(): void
    {
        config()->set(['game-guilds.enabled' => false, 'game-guilds.wars_enabled' => false]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertDatabaseCount('game_guilds', 1);
        $this->assertDatabaseCount('game_guild_memberships', 1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_dry_run_is_read_only_and_repeated_publication_preserves_portal_settings(): void
    {
        $this->artisan('game:sync:guilds --dry-run')->assertSuccessful();
        $this->assertDatabaseCount('game_guilds', 0);
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $guild = GameGuild::query()->sole();
        $guild->update(['description' => 'Local description', 'recruitment_mode' => 'open']);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertDatabaseCount('game_guilds', 1);
        $this->assertSame('Local description', $guild->refresh()->description);
        $this->assertSame('open', $guild->recruitment_mode);
    }

    public function test_failures_and_partial_snapshots_preserve_the_previous_publication(): void
    {
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->driver->fail = true;
        $this->artisan('game:sync:guilds')->assertFailed();
        $this->assertNull(GameGuild::query()->sole()->source_missing_at);
        $this->driver->fail = false;
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => []]);
        $this->artisan('game:sync:guilds')->assertFailed();
        $this->assertNull(GameGuild::query()->sole()->source_missing_at);
    }

    public function test_successful_empty_source_marks_missing_without_erasing_historical_identity(): void
    {
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->driver->guilds = new GameGuildSnapshotData(['guilds' => [], 'ranks' => [],
            'memberships' => [], 'invites' => []]);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $this->assertNotNull(GameGuild::query()->sole()->source_missing_at);
        $this->assertSame(0, app(GuildQueries::class)->guilds()->count());
        $this->assertDatabaseCount('game_guilds', 1);
    }

    public function test_reused_source_id_does_not_inherit_an_older_guilds_portal_metadata(): void
    {
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $old = GameGuild::query()->sole();
        $old->update(['description' => 'Private old guild settings', 'recruitment_mode' => 'open']);
        $datasets = $this->driver->guilds->datasets;
        $datasets['guilds'][0]['creationdata'] = 2000;
        $datasets['guilds'][0]['name'] = 'New Guild';
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $new = app(GuildQueries::class)->guilds()->sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertNull($new->description);
        $this->assertSame('invitation_only', $new->recruitment_mode);
        $this->assertNotNull($old->refresh()->source_missing_at);
    }

    public function test_invalid_cross_guild_rank_never_partially_replaces_a_valid_publication(): void
    {
        $this->artisan('game:sync:guilds')->assertSuccessful();
        $datasets = $this->driver->guilds->datasets;
        $datasets['memberships'][0]['rank_id'] = '999';
        $this->driver->guilds = new GameGuildSnapshotData($datasets);
        $this->artisan('game:sync:guilds')->assertFailed();
        $this->assertDatabaseHas('game_guild_memberships', ['external_id' => '42', 'source_missing_at' => null]);
    }

    public function test_war_kills_are_idempotent_and_scores_follow_corrected_source_events(): void
    {
        $war = ['external_id' => '8', 'guild_one_id' => '1', 'guild_two_id' => '2', 'name1' => 'Knights',
            'name2' => 'Mages', 'status' => 1, 'started' => 1000, 'ended' => 2000];
        $kill = ['external_id' => '9', 'guild_id' => '1', 'target_guild_id' => '2',
            'war_id' => '8', 'killer' => 'Old Name', 'target' => 'Target', 'occurred_at' => 1500];
        $this->driver->wars = new GameGuildSnapshotData(['wars' => [$war], 'kills' => [$kill]]);
        $this->artisan('game:sync:guild-wars')->assertSuccessful();
        $this->artisan('game:sync:guild-wars')->assertSuccessful();
        $this->assertDatabaseCount('game_guild_war_kills', 1);
        $score = app(GuildWarQueries::class)->score(GameGuildWar::query()->sole());
        $this->assertSame([1, 0, 'one'], [$score['one'], $score['two'], $score['outcome']]);
        $this->driver->wars = new GameGuildSnapshotData(['wars' => [$war], 'kills' => []]);
        $this->artisan('game:sync:guild-wars')->assertSuccessful();
        $this->assertSame('draw', app(GuildWarQueries::class)->score(GameGuildWar::query()->sole())['outcome']);
    }
}
