<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Data\HighscoreCategoryData;
use App\Application\GameCharacter\Highscores\ListPublicCharacterHighscores;
use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeliveryReaderInterface;
use App\Application\GameDriver\Contracts\GameDriverSchemaInspectorInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameDriver\SynchronizeGameCharacters;
use App\Application\GameGuild\Data\GuildCreationData;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameDriver\GameCharacter;
use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyTfsGameDriver;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSkillProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsProfileFactory;
use Laac\TfsGameDriver\TfsColumnSkillProfile;
use Laac\TfsGameDriver\TfsCompositeSkillProfile;
use Laac\TfsGameDriver\TfsHighscoreCatalog;
use Laac\TfsGameDriver\TfsProfileRegistry;
use Tests\Support\GameDriver\NekiroDeathSchemaFixture;
use Tests\TestCase;

class TfsGameDriverCharacterIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $gameDatabasePath;

    private string $vocationXmlPath;

    protected function setUp(): void
    {
        parent::setUp();

        $path = tempnam(sys_get_temp_dir(), 'laac-tfs-characters-');
        $this->assertIsString($path);
        $this->gameDatabasePath = $path;
        $vocationPath = tempnam(sys_get_temp_dir(), 'laac-tfs-vocations-');
        $this->assertIsString($vocationPath);
        $this->vocationXmlPath = $vocationPath;
        file_put_contents($this->vocationXmlPath, <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<vocations>
    <vocation id="0" name="None" fromvoc="0" />
    <vocation id="4" name="Warrior" fromvoc="4" />
    <vocation id="12" name="Druid" fromvoc="12" />
    <vocation id="20" name="Werewolf Form Druid" fromvoc="20" />
    <vocation id="21" name="Elder Form Druid" fromvoc="21" />
    <vocation id="23" name="Cobra Form Druid" fromvoc="23" />
</vocations>
XML);
        config()->set('database.connections.game', [
            'driver' => 'sqlite',
            'database' => $this->gameDatabasePath,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        config()->set('game-driver.driver', 'tfs');
        config()->set('game-driver.profile', 'nekiro-1.5-8.6');
        config()->set('game-driver.server_key', 'primary');
        config()->set('game-vocations.profiles', [
            'nekiro-1.5-8.6' => [
                'catalog_path' => $this->vocationXmlPath,
                'public_aliases' => ['20' => '12', '21' => '12', '23' => '12'],
            ],
        ]);
        DB::purge('game');
        $this->createAccountsTable();
        $this->createPlayersTable();
        Schema::connection('game')->create('players_online', function (Blueprint $table): void {
            $table->integer('player_id')->primary();
        });
        NekiroDeathSchemaFixture::create(DB::connection('game'));
    }

    protected function tearDown(): void
    {
        app(DatabaseManager::class)->purge('game');

        if (isset($this->gameDatabasePath) && file_exists($this->gameDatabasePath)) {
            unlink($this->gameDatabasePath);
        }

        if (isset($this->vocationXmlPath) && file_exists($this->vocationXmlPath)) {
            unlink($this->vocationXmlPath);
        }

        parent::tearDown();
    }

    public function test_nekiro_reader_declares_capability_pages_by_id_and_maps_canonical_fields(): void
    {
        $this->seedPlayer(1, 10, 'Visible Knight', lastLogin: 1_700_000_000, lastLogout: 1_700_000_100);
        $this->seedPlayer(2, 20, 'Pending Deletion Knight', deletion: 1700000000);
        $this->seedPlayer(3, 30, 'Deleted God', deletion: 1700000001, groupId: 6);
        $driver = app(ResolveActiveGameDriver::class)->resolve();

        $this->assertTrue($driver->descriptor()->supports(GameDriverCapability::CharacterBulkRead));
        $this->assertInstanceOf(GameCharacterBulkReaderInterface::class, $driver);
        $first = $driver->readCharacterBulkBatch(null, 2);

        $this->assertFalse($first->complete);
        $this->assertSame('2', $first->nextCursor?->value);
        $this->assertSame(['1', '2'], array_map(
            static fn ($character): string => $character->externalCharacterId,
            $first->characters,
        ));
        $this->assertSame('10', $first->characters[0]->externalAccountId);
        $this->assertSame('1000', $first->characters[0]->experience);
        $this->assertSame('Warrior', $first->characters[0]->vocationName);
        $this->assertSame('4', $first->characters[0]->vocationGroupKey);
        $this->assertSame('Warrior', $first->characters[0]->vocationGroupName);
        $this->assertSame('male', $first->characters[0]->sexKey);
        $this->assertEquals(new DateTimeImmutable('@1700000000'), $first->characters[0]->lastLoginAt);
        $this->assertTrue($first->characters[0]->visible);
        $this->assertFalse($first->characters[0]->privileged);
        $this->assertFalse($first->characters[1]->visible);

        $second = $driver->readCharacterBulkBatch(new GameSyncCursorData('2'), 2);
        $this->assertTrue($second->complete);
        $this->assertFalse($second->characters[0]->visible);
        $this->assertTrue($second->characters[0]->privileged);
    }

    public function test_character_town_read_is_scoped_to_the_owner_and_uses_optional_names(): void
    {
        $this->seedPlayer(1, 10, 'Visible Knight');
        $this->seedPlayer(2, 10, 'Deleted Knight');
        $this->seedPlayer(3, 10, 'Unknown Town');
        $players = DB::connection('game')->table('players');
        (clone $players)->whereIn('id', [1, 2])->update(['town_id' => 7]);
        (clone $players)->where('id', 2)->update(['deletion' => 1]);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameCharacterDeliveryReaderInterface::class, $driver);

        $town = $driver->readCharacterDelivery('10', '1');
        $this->assertSame(7, $town?->townId);
        $this->assertNull($town->townName);
        $this->assertNull($driver->readCharacterDelivery('20', '1'));
        $this->assertNull($driver->readCharacterDelivery('10', '2'));
        $this->assertSame(0, $driver->readCharacterDelivery('10', '3')?->townId);
        $this->assertSame(10, $town->level);

        Schema::connection('game')->create('towns', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        DB::connection('game')->table('towns')->insert(['id' => 7, 'name' => 'Thais']);
        $this->assertSame('Thais', $driver->readCharacterDelivery('10', '1')?->townName);
    }

    public function test_technical_druid_form_keeps_its_source_key_but_publishes_the_druid_alias(): void
    {
        $this->seedPlayer(20, 200, 'Transformed Druid', vocation: 20);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameCharacterBulkReaderInterface::class, $driver);

        $source = $driver->readCharacterBulkBatch(null, 10)->characters[0];

        $this->assertSame('20', $source->vocationKey);
        $this->assertSame('Druid', $source->vocationName);
        $this->assertSame('12', $source->vocationGroupKey);
        $this->assertSame('Druid', $source->vocationGroupName);

        $result = app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);
        $this->assertTrue($result->successful());
        $this->assertDatabaseHas('game_characters', [
            'external_character_id' => '20',
            'vocation_key' => '20',
            'vocation_name' => 'Druid',
            'vocation_group_key' => '12',
            'vocation_group_name' => 'Druid',
        ]);
    }

    public function test_character_without_a_vocation_is_published_as_none(): void
    {
        $this->seedPlayer(1, 100, 'Rooker', vocation: 0);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameCharacterBulkReaderInterface::class, $driver);

        $character = $driver->readCharacterBulkBatch(null, 10)->characters[0];

        $this->assertSame('0', $character->vocationKey);
        $this->assertSame('None', $character->vocationName);
        $this->assertSame('0', $character->vocationGroupKey);
        $this->assertSame('None', $character->vocationGroupName);
    }

    public function test_each_resolved_driver_uses_its_own_profile_scoped_vocation_catalog(): void
    {
        $this->seedPlayer(1, 100, 'Profile Scoped Warrior', vocation: 4);
        $firstDriver = app(ResolveActiveGameDriver::class)->resolve();
        $secondPath = tempnam(sys_get_temp_dir(), 'laac-tfs-vocations-second-');
        $this->assertIsString($secondPath);

        try {
            file_put_contents(
                $secondPath,
                '<vocations><vocation id="4" name="Knight" fromvoc="4"/></vocations>',
            );
            config()->set('game-vocations.profiles', [
                'nekiro-1.5-8.6' => ['catalog_path' => $secondPath, 'public_aliases' => []],
            ]);
            $secondDriver = app(ResolveActiveGameDriver::class)->resolve();
            $this->assertInstanceOf(GameCharacterBulkReaderInterface::class, $firstDriver);
            $this->assertInstanceOf(GameCharacterBulkReaderInterface::class, $secondDriver);

            $this->assertSame(
                'Warrior',
                $firstDriver->readCharacterBulkBatch(null, 10)->characters[0]->vocationName,
            );
            $this->assertSame(
                'Knight',
                $secondDriver->readCharacterBulkBatch(null, 10)->characters[0]->vocationName,
            );
        } finally {
            if (file_exists($secondPath)) {
                unlink($secondPath);
            }
        }
    }

    public function test_schema_inspection_reports_missing_players_columns_without_raw_schema_details(): void
    {
        Schema::connection('game')->table('players', function (Blueprint $table): void {
            $table->dropColumn('deletion');
        });
        $driver = app(ResolveActiveGameDriver::class)->resolve();

        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $result = $driver->inspectGameSchema();

        $this->assertFalse($result->compatible);
        $this->assertSame(['players.required_columns_missing'], $result->issueCodes);
    }

    public function test_nekiro_tutors_and_senior_tutors_are_public_but_gamemasters_are_not(): void
    {
        $this->seedPlayer(1, 10, 'Tutor', groupId: 2);
        $this->seedPlayer(2, 20, 'Senior Tutor', groupId: 3);
        $this->seedPlayer(3, 30, 'Gamemaster', groupId: 4);
        $this->assertTrue(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());

        $reader = app(ListPublicCharacterHighscores::class);
        foreach (['level', 'sword'] as $category) {
            $ranking = $reader->list('primary', null, 25, 1, $category);
            $this->assertSame(['Senior Tutor', 'Tutor'], $ranking->pluck('name')->all());
        }

        $this->get('/characters/Tutor')->assertOk();
        $this->get('/characters/Senior%20Tutor')->assertOk();
        $this->get('/characters/Gamemaster')->assertNotFound();
    }

    public function test_schema_inspection_reports_a_missing_players_table_with_a_safe_code(): void
    {
        Schema::connection('game')->drop('players');
        $driver = app(ResolveActiveGameDriver::class)->resolve();

        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $result = $driver->inspectGameSchema();

        $this->assertFalse($result->compatible);
        $this->assertSame(['players.table_missing'], $result->issueCodes);
    }

    public function test_stock_modern_profiles_read_characters_without_extended_visibility_columns(): void
    {
        $this->seedPlayer(5, 500, 'Stock Knight');
        foreach (['nekiro-1.5-8.6', 'tfs-1.4.2', 'tfs-1.6'] as $profile) {
            config()->set('game-driver.profile', $profile);
            config()->set('game-vocations.profiles', [$profile => ['catalog_path' => $this->vocationXmlPath]]);
            $driver = app(ResolveActiveGameDriver::class)->resolve();
            $this->assertInstanceOf(GameCharacterBulkReaderInterface::class, $driver);
            $this->assertSame($profile, $driver->descriptor()->profile);
            $this->assertSame('Stock Knight', $driver->readCharacterBulkBatch(null, 10)->characters[0]->name);
        }
    }

    public function test_legacy_readers_scope_players_skills_online_and_summon_deaths_to_one_world(): void
    {
        config()->set('game-driver.profile', 'tfs-0.4');
        config()->set('game-driver.legacy_world_id', 7);
        config()->set('game-vocations.profiles', ['tfs-0.4' => ['catalog_path' => $this->vocationXmlPath]]);
        $source = DB::connection('game');
        $this->seedPlayer(5, 105, 'First Knight');
        $this->seedPlayer(6, 106, 'Second Knight');
        $this->seedPlayer(7, 107, 'Other World');
        foreach (['world_id', 'online', 'promotion', 'deleted'] as $column) {
            $source->statement("ALTER TABLE players ADD COLUMN {$column} INTEGER DEFAULT 0");
        }
        $source->statement('DROP TABLE accounts');
        $source->statement('CREATE TABLE accounts (id INTEGER PRIMARY KEY, group_id INTEGER)');
        $source->statement('INSERT INTO accounts VALUES (105,1),(106,1),(107,1)');
        $source->statement('UPDATE players SET world_id=7, online=2 WHERE id IN (5,6)');
        $source->statement('CREATE TABLE player_skills (player_id INTEGER, skillid INTEGER, value INTEGER, count INTEGER)');
        foreach ([5, 6] as $player) {
            foreach (range(0, 6) as $skill) {
                $source->table('player_skills')->insert([
                    'player_id' => $player, 'skillid' => $skill, 'value' => 25, 'count' => 8,
                ]);
            }
        }
        $source->statement('DROP TABLE player_deaths');
        $source->statement('CREATE TABLE player_deaths (id INTEGER, player_id INTEGER, date INTEGER, level INTEGER)');
        $source->statement('CREATE TABLE killers (id INTEGER, death_id INTEGER, final_hit INTEGER)');
        $source->statement('CREATE TABLE player_killers (kill_id INTEGER, player_id INTEGER)');
        $source->statement('CREATE TABLE environment_killers (kill_id INTEGER, name TEXT)');
        $source->statement('INSERT INTO player_deaths VALUES (1,5,1700000000,8),(2,7,1700000001,8)');
        $source->statement('INSERT INTO killers VALUES (11,1,1)');
        $source->statement('INSERT INTO player_killers VALUES (11,6)');
        $source->statement("INSERT INTO environment_killers VALUES (11,'Summon')");

        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(LegacyTfsGameDriver::class, $driver);
        $batch = $driver->readCharacterBulkBatch(null, 10);
        $this->assertSame(['5', '6'], array_column($batch->characters, 'externalCharacterId'));
        $this->assertSame(25, collect($batch->characters[0]->skills)->firstWhere('key', 'sword')->value);
        $online = $driver->readOnlineSnapshotBatch(null, 1);
        $source->statement('UPDATE players SET online=0');
        $this->assertSame('6', $driver->readOnlineSnapshotBatch($online->nextCursor, 1)
            ->characters[0]->character->externalCharacterId);
        $deaths = iterator_to_array($driver->readDeathSnapshot(5, 2, 20));
        $this->assertCount(1, $deaths);
        $this->assertSame('Second Knight', $deaths[0]->killerName);
        $source->table('accounts')->where('id', 106)->update(['group_id' => 3]);
        $protected = iterator_to_array($driver->readDeathSnapshot(5, 2, 20));
        $this->assertSame('Summon', $protected[0]->killerName);
    }

    public function test_legacy_houses_and_guilds_do_not_mix_worlds_with_overlapping_house_ids(): void
    {
        config()->set('game-driver.profile', 'tfs-0.4');
        config()->set('game-driver.legacy_world_id', 7);
        config()->set('game-driver.legacy_guild_halls', true);
        $source = DB::connection('game');
        $source->statement('ALTER TABLE players ADD COLUMN world_id INTEGER DEFAULT 7');
        $source->statement('ALTER TABLE players ADD COLUMN rank_id INTEGER DEFAULT 1');
        $source->statement("ALTER TABLE players ADD COLUMN guildnick TEXT DEFAULT ''");
        $this->seedPlayer(5, 105, 'First Knight');
        $source->statement('CREATE TABLE guilds (id INTEGER, world_id INTEGER, name TEXT, ownerid INTEGER, creationdata INTEGER)');
        $source->statement("INSERT INTO guilds VALUES (1,7,'First',5,0),(2,7,'Second',6,0),(3,2,'Foreign',7,0)");
        $source->statement('CREATE TABLE guild_ranks (id INTEGER, guild_id INTEGER, name TEXT, level INTEGER)');
        $source->statement("INSERT INTO guild_ranks VALUES (1,1,'Leader',3),(2,3,'Leader',3)");
        $source->statement('CREATE TABLE guild_invites (player_id INTEGER, guild_id INTEGER)');
        $source->statement('INSERT INTO guild_invites VALUES (5,2),(5,3)');
        $source->statement('CREATE TABLE guild_wars (id INTEGER, guild_id INTEGER, enemy_id INTEGER, begin INTEGER, end INTEGER, status INTEGER)');
        $source->statement('INSERT INTO guild_wars VALUES (11,1,2,100,200,4),(12,1,3,100,200,1)');
        $source->statement('CREATE TABLE guild_kills (id INTEGER, war_id INTEGER, guild_id INTEGER, death_id INTEGER)');
        $source->statement('DROP TABLE player_deaths');
        $source->statement('CREATE TABLE player_deaths (id INTEGER, player_id INTEGER, date INTEGER)');
        $source->statement('CREATE TABLE killers (id INTEGER, death_id INTEGER, final_hit INTEGER)');
        $source->statement('CREATE TABLE player_killers (kill_id INTEGER, player_id INTEGER)');
        $source->statement('CREATE TABLE houses (id INTEGER, world_id INTEGER, name TEXT, town INTEGER, size INTEGER, beds INTEGER,
            rent INTEGER, owner INTEGER, guild INTEGER, paid INTEGER, warnings INTEGER)');
        $source->statement("INSERT INTO houses VALUES (1,7,'Guildhall',1,5,1,100,2,1,0,0),(1,2,'Foreign',2,1,0,0,0,0,0,0)");
        $source->statement('CREATE TABLE house_auctions (house_id INTEGER, world_id INTEGER, bid INTEGER, endtime INTEGER)');
        $source->statement('INSERT INTO house_auctions VALUES (1,2,999,999),(1,7,100,100)');

        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(LegacyTfsGameDriver::class, $driver);
        $guilds = $driver->readGuilds(2)->datasets;
        $this->assertEqualsCanonicalizing(['1', '2'], array_column($guilds['guilds'], 'external_id'));
        $this->assertSame(['1'], array_column($guilds['ranks'], 'external_id'));
        $this->assertSame(['5'], array_column($guilds['memberships'], 'character_id'));
        $this->assertSame(['5:2'], array_column($guilds['invites'], 'external_id'));
        $wars = $driver->readGuildWars(1)->datasets['wars'];
        $this->assertSame(['11'], array_column($wars, 'external_id'));
        $this->assertSame(1, (int) $wars[0]['status']);
        $houses = $driver->readHouses(1)->houses;
        $this->assertCount(1, $houses);
        $this->assertSame('guild', $houses[0]['owner_kind']);
        $this->assertSame('2', $houses[0]['owner_id']);
        $this->assertSame('6', $houses[0]['representative_id']);
        $this->assertSame('guild_house', $houses[0]['source_type']);
        $this->assertSame(100, $houses[0]['native_bid']);
    }

    public function test_legacy_founder_role_and_recipient_follow_character_ownership_and_world(): void
    {
        config()->set('game-driver.profile', 'tfs-0.4');
        config()->set('game-driver.legacy_world_id', 7);
        config()->set('game-account.runtime_connection_name', 'game');
        config()->set('game-account.enabled', false);
        config()->set('game-vocations.profiles', ['tfs-0.4' => ['catalog_path' => $this->vocationXmlPath]]);
        $source = DB::connection('game');
        foreach (['world_id', 'rank_id', 'deleted', 'online'] as $column) {
            $source->statement("ALTER TABLE players ADD COLUMN {$column} INTEGER DEFAULT 0");
        }
        $source->statement("ALTER TABLE players ADD COLUMN guildnick TEXT DEFAULT ''");
        $source->statement('DROP TABLE accounts');
        $source->statement('CREATE TABLE accounts (id INTEGER PRIMARY KEY, group_id INTEGER,
            premdays INTEGER, lastday INTEGER)');
        $source->statement('INSERT INTO accounts VALUES (105,1,1,0)');
        $source->statement('CREATE TABLE guilds (id INTEGER PRIMARY KEY, world_id INTEGER, name TEXT, ownerid INTEGER,
            creationdata INTEGER, checkdata INTEGER, motd TEXT, UNIQUE(world_id,name))');
        $source->statement('CREATE TABLE guild_ranks (id INTEGER PRIMARY KEY,guild_id INTEGER,level INTEGER)');
        $source->statement('CREATE TRIGGER founder_ranks AFTER INSERT ON guilds BEGIN
            INSERT INTO guild_ranks(guild_id,level) VALUES (NEW.id,1),(NEW.id,2),(NEW.id,3); END');
        $source->statement('CREATE TABLE bans (type INTEGER,value INTEGER,active INTEGER,expires INTEGER)');
        $this->seedPlayer(5, 105, 'Founder');
        $source->table('players')->where('id', 5)->update(['world_id' => 7]);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(LegacyTfsGameDriver::class, $driver);
        $request = new GuildCreationData('105', '5', 'My Guild', time(), 1, true, 0, 1);
        $driver->assertGuildCreationEligible($request);
        $guild = $driver->createGuild($request);
        $this->assertSame(3, $source->table('guild_ranks')->count());
        $this->assertSame('leader', $driver->guildRole($guild, ['105'], $request->createdAt));
        $this->assertSame('outsider', $driver->guildRole($guild, ['105'], $request->createdAt - 1));
        $this->assertSame(10, $driver->readCharacterDelivery('105', '5')?->level);
        $this->assertNull($driver->readCharacterDelivery('106', '5'));
        $source->table('bans')->insert(['type' => 3, 'value' => 105, 'active' => 1, 'expires' => -1]);
        $this->assertSame('outsider', $driver->guildRole($guild, ['105'], $request->createdAt));
        $source->table('players')->where('id', 5)->update(['world_id' => 8]);
        $this->assertNull($driver->readCharacterDelivery('105', '5'));
        $this->expectException(GuildActionRejectedException::class);
        $driver->createGuild($request);
    }

    public function test_nekiro_reader_publishes_an_end_to_end_character_read_model(): void
    {
        $this->seedPlayer(5, 500, 'End To End Knight');

        $result = app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);

        $this->assertTrue($result->successful());
        $character = GameCharacter::query()->sole();
        $this->assertSame('5', $character->external_character_id);
        $this->assertSame('500', $character->external_account_id);
        $this->assertSame('End To End Knight', $character->name);
        $this->assertSame('Warrior', $character->vocation_name);
        $this->assertFalse($character->privileged);
        $this->assertSame($result->runId, $character->last_sync_run_id);
    }

    public function test_online_reader_freezes_membership_and_character_values_between_batches(): void
    {
        $this->seedPlayer(1, 10, 'Alpha');
        $this->seedPlayer(2, 20, 'Beta');
        $this->seedPlayer(3, 30, 'Gamma');
        DB::connection('game')->table('players_online')->insert([['player_id' => 1], ['player_id' => 2]]);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameOnlineSnapshotReaderInterface::class, $driver);
        $first = $driver->readOnlineSnapshotBatch(null, 1);
        DB::connection('game')->table('players_online')->where('player_id', 2)->delete();
        DB::connection('game')->table('players_online')->insert(['player_id' => 3]);
        DB::connection('game')->table('players')->where('id', 2)->update(['name' => 'Changed']);
        $second = $driver->readOnlineSnapshotBatch($first->nextCursor, 1);

        $this->assertTrue($second->complete);
        $this->assertSame('Beta', $second->characters[0]->character->name);
        $this->assertEquals($first->characters[0]->observedAt, $second->characters[0]->observedAt);
        $next = $driver->readOnlineSnapshotBatch(null, 10);
        $this->assertSame(['Alpha', 'Gamma'], array_map(fn ($item) => $item->character->name, $next->characters));
    }

    public function test_online_reader_rejects_a_truncated_capture_instead_of_publishing_it(): void
    {
        config()->set('game-online.maximum_characters', 1);
        $this->seedPlayer(1, 10, 'Alpha');
        $this->seedPlayer(2, 20, 'Beta');
        DB::connection('game')->table('players_online')->insert([['player_id' => 1], ['player_id' => 2]]);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameOnlineSnapshotReaderInterface::class, $driver);
        $this->expectException(GameDriverOperationException::class);
        $driver->readOnlineSnapshotBatch(null, 10);
    }

    public function test_schema_check_reports_missing_online_table(): void
    {
        Schema::connection('game')->drop('players_online');
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $this->assertContains('players_online.table_missing', $driver->inspectGameSchema()->issueCodes);
    }

    public function test_bulk_imports_nekiro_skills_while_online_does_not_read_them(): void
    {
        $this->seedPlayer(1, 10, 'Skilled');
        DB::connection('game')->table('players')->where('id', 1)->update(['skill_sword' => 5, 'skill_fist' => 0]);
        $result = app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk);
        $this->assertTrue($result->successful());
        $this->assertDatabaseCount('game_character_skills', 8);
        $this->assertDatabaseHas('game_character_skills', ['skill_key' => 'sword', 'value' => 5]);
        $this->assertDatabaseHas('game_character_skills', ['skill_key' => 'fist', 'value' => 0]);
        Schema::connection('game')->table('players', fn (Blueprint $table) => $table->dropColumn('skill_sword'));
        DB::connection('game')->table('players_online')->insert(['player_id' => 1]);
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameOnlineSnapshotReaderInterface::class, $driver);
        $this->assertNull($driver->readOnlineSnapshotBatch(null, 10)->characters[0]->character->skills);
        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $this->assertContains('players.required_columns_missing', $driver->inspectGameSchema()->issueCodes);
    }

    public function test_registered_custom_skill_profile_can_sync_and_publish_a_custom_ranking(): void
    {
        Schema::connection('game')->table('players', function (Blueprint $table): void {
            $table->unsignedInteger('skill_alchemy')->default(5);
        });
        $this->seedPlayer(1, 10, 'Alchemist');
        config()->set('game-vocations.profiles', ['custom-ots' => ['catalog_path' => $this->vocationXmlPath]]);
        app(TfsProfileRegistry::class)->register('custom-ots', fn () => app(NekiroTfsProfileFactory::class)->create(
            'custom-ots', new TfsCompositeSkillProfile([
                new NekiroTfsCharacterSkillProfile, new TfsColumnSkillProfile(['alchemy' => ['skill_alchemy', null]]),
            ]),
        ), [...app(TfsHighscoreCatalog::class)->categories(), new HighscoreCategoryData('alchemy', 'Alchemy')]);
        config()->set('game-driver.profile', 'custom-ots');
        $this->assertTrue(app(SynchronizeGameCharacters::class)->synchronize(GameSyncMode::Bulk)->successful());
        $this->assertDatabaseHas('game_characters', ['driver_profile' => 'custom-ots']);
        $this->assertDatabaseCount('game_character_skills', 9);
        $ranking = app(ListPublicCharacterHighscores::class)->list('primary', null, 25, 1, 'alchemy');
        $this->assertSame(['Alchemist'], $ranking->pluck('name')->all());
        $this->assertSame([5], $ranking->pluck('score')->all());
    }

    public function test_schema_check_reports_a_missing_death_table(): void
    {
        Schema::connection('game')->drop('player_deaths');
        $driver = app(ResolveActiveGameDriver::class)->resolve();
        $this->assertInstanceOf(GameDriverSchemaInspectorInterface::class, $driver);
        $this->assertContains('player_deaths.table_missing', $driver->inspectGameSchema()->issueCodes);
    }

    private function createAccountsTable(): void
    {
        Schema::connection('game')->create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 32);
            $table->char('password', 40);
            $table->char('secret', 16)->nullable();
            $table->integer('type')->default(1);
            $table->unsignedInteger('premium_ends_at')->default(0);
            $table->string('email')->default('');
            $table->integer('creation')->default(0);
        });
    }

    private function createPlayersTable(): void
    {
        Schema::connection('game')->create('players', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->integer('group_id')->default(1);
            $table->integer('account_id');
            $table->integer('level')->default(1);
            $table->integer('vocation')->default(0);
            $table->unsignedInteger('town_id')->default(0);
            $table->unsignedBigInteger('experience')->default(0);
            $table->integer('sex')->default(0);
            $table->unsignedBigInteger('lastlogin')->default(0);
            $table->unsignedBigInteger('lastlogout')->default(0);
            $table->bigInteger('deletion')->default(0);
            $table->integer('maglevel')->default(0);
            $table->unsignedBigInteger('manaspent')->default(0);
            foreach (['fist', 'club', 'sword', 'axe', 'dist', 'shielding', 'fishing'] as $skill) {
                $table->unsignedInteger('skill_'.$skill)->default(10);
                $table->unsignedBigInteger('skill_'.$skill.'_tries')->default(0);
            }
        });
    }

    private function seedPlayer(
        int $id,
        int $accountId,
        string $name,
        int $lastLogin = 0,
        int $lastLogout = 0,
        int $deletion = 0,
        int $groupId = 1,
        int $vocation = 4,
    ): void {
        DB::connection('game')->table('players')->insert([
            'id' => $id,
            'name' => $name,
            'group_id' => $groupId,
            'account_id' => $accountId,
            'level' => 10,
            'vocation' => $vocation,
            'experience' => 1000,
            'sex' => 1,
            'lastlogin' => $lastLogin,
            'lastlogout' => $lastLogout,
            'deletion' => $deletion,
        ]);
    }
}
