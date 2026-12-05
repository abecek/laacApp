<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Laac\TfsGameDriver\Bridge\DatabaseBridgeTransport;
use Tests\TestCase;

/** The Lua suite verifies this SQL snapshot matches its actual generator; execute it on a disposable MariaDB. */
class GuildActivitySqlMariaDbTest extends TestCase
{
    public function test_activity_query_quotes_reserved_aliases_and_reads_the_immutable_command(): void
    {
        if (getenv('LAAC_TEST_MARIADB_GUILDS') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_GUILDS=1 for the disposable activity SQL check.');
        }
        $databaseName = 'laac_activity_sql_test_'.bin2hex(random_bytes(6));
        $settings = ['driver' => 'mysql', 'host' => getenv('LAAC_GUILDS_MARIADB_HOST') ?: 'app-db',
            'port' => 3306, 'username' => getenv('LAAC_GUILDS_MARIADB_USER') ?: 'root',
            'password' => getenv('LAAC_GUILDS_MARIADB_PASSWORD') ?: 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        config()->set('database.connections.activity_sql_admin', $settings);
        $admin = DB::connection('activity_sql_admin');
        $admin->statement('CREATE DATABASE `'.$databaseName.'`');
        try {
            config()->set('database.connections.activity_sql_source', [...$settings, 'database' => $databaseName]);
            $source = DB::connection('activity_sql_source');
            $source->unprepared(file_get_contents(base_path('integrations/tfs/shared/sql/001_bridge.sql')));
            $source->getSchemaBuilder()->create('guilds', function (Blueprint $table): void {
                $table->unsignedInteger('id')->primary();
                $table->unsignedBigInteger('creationdata');
                $table->unsignedInteger('ownerid');
                $table->string('name');
            });
            $source->table('guilds')->insert(['id' => 1, 'creationdata' => 1000, 'name' => 'Knights', 'ownerid' => 42]);
            $payload = json_encode(['guild_id' => '1', 'guild_created' => '1000', 'event' => 'invitation',
                'actor' => 'Leader', 'character' => 'Knight', 'details' => '', 'occurred_at' => (string) time()],
                JSON_THROW_ON_ERROR);
            $source->table('laac_bridge_commands')->insert(['id' => str_repeat('A', 26),
                'protocol_version' => 1, 'server_key' => 'primary', 'profile' => 'nekiro-1.5-8.6',
                'operation' => 'guild.activity.v1', 'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
                'created_at' => time(), 'expires_at' => time() + 300]);
            $sql = file_get_contents(base_path('tests/Fixtures/tfs-bridge/guild-activity-read.sql'));
            try {
                $source->selectOne(str_replace('AS `character`', 'AS character', $sql));
                $this->fail('The old reserved-word alias unexpectedly parsed.');
            } catch (QueryException $exception) {
                $this->assertSame(1064, $exception->errorInfo[1]);
            }
            $row = $source->selectOne($sql);
            $this->assertNotNull($row);
            $this->assertSame('Knight', $row->character);
            $this->assertSame('Leader', $row->actor);
            $this->assertSame('invitation', $row->event);
            $this->assertSame('Knights', $row->guild_name);
            $this->assertSame('1000', $row->current_created);
            $this->assertSame('42', $row->current_leader);
            $this->assertSame(1, (int) $row->valid_types);
            $this->assertSame(0, (int) $row->expired);
            $source->table('laac_bridge_commands')->update(['payload_hash' => str_repeat('0', 64)]);
            $this->assertNull($source->selectOne($sql), 'A corrupt immutable payload escaped the SQL guard.');
            $metricsDdl = file_get_contents(base_path('integrations/tfs/shared/sql/009_bridge_metrics.sql'));
            $source->unprepared($metricsDdl);
            $source->unprepared($metricsDdl);
            $source->table('laac_bridge_commands')->update(['profile' => 'test']);
            $pendingSql = file_get_contents(base_path('tests/Fixtures/tfs-bridge/workload-pending.sql'));
            $pending = $source->selectOne($pendingSql);
            $this->assertSame(1, (int) $pending->pending);
            $this->assertSame(1, (int) $pending->notifications);
            $source->table('laac_bridge_metrics')->insert(['server_key' => 'primary', 'profile' => 'test',
                'checked_at' => time(), 'metrics' => '{"pending":3}']);
            $transport = new DatabaseBridgeTransport($source);
            $this->assertSame(3, $transport->metrics('primary', 'test')['pending']);
            $this->assertNull($transport->metrics('primary', 'other-profile'));
        } finally {
            DB::purge('activity_sql_source');
            $admin->statement('DROP DATABASE `'.$databaseName.'`');
            DB::purge('activity_sql_admin');
        }
    }
}
