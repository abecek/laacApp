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
                'leader_id' => '42']);
            $this->assertSame('2026-11-08 12:00:00', $connection->table('game_guilds')->value('observed_at'));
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
