<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Exercise the complete DDL on a disposable database, never the configured application database. */
class GuildMigrationMariaDbTest extends TestCase
{
    public function test_guild_schema_supports_strict_legacy_timestamp_defaults_and_rolls_back(): void
    {
        if (getenv('LAAC_TEST_MARIADB_GUILDS') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_GUILDS=1 for the disposable MariaDB migration check.');
        }
        $databaseName = 'laac_guild_migration_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_GUILDS_MARIADB_HOST') ?: 'app-db',
            'port' => 3306, 'username' => getenv('LAAC_GUILDS_MARIADB_USER') ?: 'root',
            'password' => getenv('LAAC_GUILDS_MARIADB_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.guild_migration_admin', $settings);
        $admin = DB::connection('guild_migration_admin');
        $admin->statement('CREATE DATABASE `'.$databaseName.'`');
        $originalSettings = config('database.connections.app');
        try {
            DB::purge('app');
            config()->set('database.connections.app', [...$settings, 'database' => $databaseName]);
            $connection = DB::connection('app');
            $connection->statement('SET SESSION explicit_defaults_for_timestamp = OFF');
            $connection->statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
            $schema = $connection->getSchemaBuilder();
            foreach (['users', 'admin_users'] as $name) {
                $schema->create($name, function (Blueprint $table): void {
                    $table->id();
                });
            }
            $migration = require database_path('migrations/2026_11_11_000001_create_guild_read_models.php');
            $migration->up();
            foreach (['game_guilds', 'game_guild_ranks', 'game_guild_memberships', 'game_guild_invites',
                'game_guild_wars', 'game_guild_war_kills', 'guild_image_files', 'guild_recruitment_requests',
                'guild_operations'] as $name) {
                $this->assertTrue($schema->hasTable($name), $name);
            }
            $connection->table('game_guilds')->insert(['server_key' => 'primary', 'driver_key' => 'tfs',
                'driver_profile' => 'nekiro-1.5-8.6', 'external_id' => '1', 'data' => '{}', 'last_sync_run_id' => 1,
                'observed_at' => '2026-11-08 12:00:00', 'name' => 'Knights', 'name_normalized' => 'knights',
                'leader_id' => '42', 'description' => 'Original full description']);
            $summaries = require database_path('migrations/2026_11_14_000002_add_short_description_to_game_guilds.php');
            $summaries->up();
            $this->assertTrue($schema->hasColumn('game_guilds', 'short_description'));
            $this->assertNull($connection->table('game_guilds')->value('short_description'));
            $connection->table('game_guilds')->update(['short_description' => str_repeat('ą', 255)]);
            $this->assertSame(str_repeat('ą', 255), $connection->table('game_guilds')->value('short_description'));
            $summaries->down();
            $this->assertFalse($schema->hasColumn('game_guilds', 'short_description'));
            $this->assertSame('Original full description', $connection->table('game_guilds')->value('description'));
            $this->assertSame('2026-11-08 12:00:00', $connection->table('game_guilds')->value('observed_at'));
            $guildId = $connection->table('game_guilds')->value('id');
            $connection->table('guild_recruitment_requests')->insert(['guild_id' => $guildId,
                'character_id' => '99', 'kind' => 'invitation', 'state' => 'pending',
                'expires_at' => '2026-11-15 12:00:00']);
            $lifecycle = require database_path('migrations/2026_11_14_000003_add_guild_recruitment_obsolescence.php');
            $lifecycle->up();
            foreach (['target_account_id', 'superseded_reason', 'superseded_from_state',
                'superseded_by_guild_id', 'superseded_guild_name'] as $column) {
                $this->assertTrue($schema->hasColumn('guild_recruitment_requests', $column));
                $this->assertNull($connection->table('guild_recruitment_requests')->value($column));
            }
            $connection->table('guild_recruitment_requests')->update(['state' => 'superseded',
                'superseded_reason' => 'joined_guild', 'superseded_from_state' => 'pending',
                'superseded_by_guild_id' => $guildId, 'superseded_guild_name' => 'Knights']);
            $lifecycle->down();
            $this->assertFalse($schema->hasColumn('guild_recruitment_requests', 'superseded_reason'));
            $this->assertSame('99', $connection->table('guild_recruitment_requests')->value('character_id'));
            $schema->create('game_bridge_operations', function (Blueprint $table): void {
                $table->char('id', 26)->primary();
            });
            $members = require database_path('migrations/2026_11_14_000001_create_guild_member_operations.php');
            $members->up();
            $leadership = require database_path('migrations/2026_11_15_000001_create_guild_lifecycle_operations.php');
            $leadership->up();
            $this->assertTrue($schema->hasTable('guild_lifecycle_operations'));
            $this->assertTrue($schema->hasColumn('game_guilds', 'deleted_at'));
            $this->assertTrue($schema->hasColumn('game_guild_memberships', 'joined_at'));
            $activity = require database_path('migrations/2026_11_18_000001_create_guild_activity_outbox.php');
            $activity->up();
            $this->assertTrue($schema->hasTable('guild_activity_outbox'));
            $connection->table('guild_activity_outbox')->insert(['guild_id' => $guildId,
                'event_key' => 'settings:test', 'payload' => '{}']);
            $this->assertNull($connection->table('guild_activity_outbox')->value('finished_at'));
            $activity->down();
            $this->assertFalse($schema->hasTable('guild_activity_outbox'));
            $sourceDdl = file_get_contents(base_path('integrations/tfs/nekiro-1.5-8.6/sql/008_guild_activity.sql'));
            $connection->unprepared($sourceDdl);
            $connection->unprepared($sourceDdl);
            $this->assertTrue($schema->hasTable('laac_bridge_ban_guild_refresh'));
            foreach ([1, 2] as $attempt) {
                $connection->table('laac_bridge_ban_guild_refresh')->insertOrIgnore([
                    'guild_id' => 1, 'guild_created' => 1000, 'last_attempt_at' => $attempt]);
            }
            $this->assertSame(1, $connection->table('laac_bridge_ban_guild_refresh')->count());
            $this->assertSame(1, $connection->table('laac_bridge_ban_guild_refresh')->value('last_attempt_at'));
            $agreements = require database_path('migrations/2026_11_21_000001_create_guild_war_agreements.php');
            $agreements->up();
            $removal = require database_path('migrations/2026_11_21_000002_add_administrative_guild_war_removal.php');
            $removal->up();
            $this->assertTrue($schema->hasTable('guild_war_agreements'));
            $this->assertTrue($schema->hasTable('guild_war_events'));
            $agreementId = $connection->table('guild_war_agreements')->insertGetId([
                'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
                'guild_one_id' => $guildId, 'guild_two_id' => 999, 'identities' => '{}', 'terms' => '{}',
                'mode' => 'consensual', 'user_id' => 1, 'expires_at' => '2026-11-20 12:00:00',
                'outcome' => 'unresolved',
            ]);
            $connection->table('guild_war_events')->insert([
                'agreement_id' => $agreementId, 'action' => 'declared', 'data' => '{}',
            ]);
            $this->assertNull($connection->table('guild_war_agreements')->value('started_at'));
            $this->assertSame(1, $connection->table('guild_war_events')->count());
            $this->assertSame('unresolved', $connection->table('guild_war_agreements')->value('outcome'));
            $this->assertTrue($schema->hasColumn('guild_war_agreements', 'deleted_at'));
            $removal->down();
            $agreements->down();
            $this->assertFalse($schema->hasTable('guild_war_events'));
            $this->assertFalse($schema->hasTable('guild_war_agreements'));
            $commandId = str_repeat('A', 26);
            $connection->table('game_bridge_operations')->insert(['id' => $commandId]);
            foreach (['42', '43'] as $characterId) {
                $connection->table('guild_character_reservations')->insert([
                    'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
                    'character_id' => $characterId, 'bridge_operation_id' => $commandId]);
            }
            $this->assertSame(2, $connection->table('guild_character_reservations')->count());
            $connection->table('guild_character_reservations')->where('character_id', '43')->delete();
            $leadership->down();
            $this->assertFalse($schema->hasTable('guild_lifecycle_operations'));
            $this->assertFalse($schema->hasColumn('game_guilds', 'deleted_at'));
            $members->down();
            $migration->down();
            $this->assertFalse($schema->hasTable('game_guilds'));
            $this->assertFalse($schema->hasTable('guild_operations'));
        } finally {
            DB::purge('app');
            config()->set('database.connections.app', $originalSettings);
            $admin->statement('DROP DATABASE `'.$databaseName.'`');
            DB::purge('guild_migration_admin');
        }
    }
}
