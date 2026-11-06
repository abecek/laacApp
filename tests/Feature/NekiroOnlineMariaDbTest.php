<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsOnlineSnapshotReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;
use Laac\TfsGameDriver\TfsCharacterRowMapper;
use Laac\TfsGameDriver\TfsVocationCatalog;
use Tests\TestCase;

/** Opt-in real-engine check; owns and removes only its uniquely named disposable database. */
class NekiroOnlineMariaDbTest extends TestCase
{
    public function test_memory_membership_is_captured_once_while_another_connection_changes_source(): void
    {
        if (getenv('LAAC_TEST_MARIADB_ONLINE') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_ONLINE=1 for the disposable local MariaDB check.');
        }

        $databaseName = 'laac_online_test_'.bin2hex(random_bytes(6));
        $settings = [
            'driver' => 'mysql', 'host' => getenv('LAAC_ONLINE_MARIADB_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_ONLINE_MARIADB_USER') ?: 'root',
            'password' => getenv('LAAC_ONLINE_MARIADB_PASSWORD') ?: 'root',
            'database' => 'mysql', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
        ];
        config()->set('database.connections.online_admin_test', $settings);
        $admin = DB::connection('online_admin_test');
        $admin->statement('CREATE DATABASE `'.$databaseName.'`');
        $xml = tempnam(sys_get_temp_dir(), 'laac-online-xml-');
        $this->assertIsString($xml);

        try {
            file_put_contents($xml, '<vocations><vocation id="0" name="None" fromvoc="0"/></vocations>');
            $settings['database'] = $databaseName;
            config()->set('database.connections.online_reader_test', $settings);
            config()->set('database.connections.online_mutator_test', $settings);
            $source = DB::connection('online_reader_test');
            $schema = $source->getSchemaBuilder();
            $schema->create('players', function (Blueprint $table): void {
                $table->engine = 'InnoDB';
                $table->integer('id')->primary();
                $table->string('name');
                foreach (['account_id', 'group_id', 'level', 'experience', 'vocation', 'sex',
                    'lastlogin', 'lastlogout', 'deleted', 'deletion', 'hide_char'] as $column) {
                    $table->integer($column)->default(0);
                }
            });
            $schema->create('players_online', function (Blueprint $table): void {
                $table->engine = 'MEMORY';
                $table->integer('player_id')->primary();
            });
            foreach ([1 => 'Alpha', 2 => 'Beta', 3 => 'Gamma'] as $id => $name) {
                $source->table('players')->insert(['id' => $id, 'name' => $name, 'account_id' => $id, 'group_id' => 1]);
            }
            $source->table('players_online')->insert([['player_id' => 1], ['player_id' => 2]]);
            $profile = new NekiroTfsCharacterSchemaProfile;
            $policy = new NekiroTfsPublicVocationPolicy(new TfsVocationCatalog($xml));
            $reader = new NekiroTfsOnlineSnapshotReader(
                $profile, $policy, new TfsCharacterRowMapper($profile, $policy), 100,
            );
            $first = $reader->read($source, null, 1);
            $mutator = DB::connection('online_mutator_test');
            $mutator->table('players_online')->where('player_id', 2)->delete();
            $mutator->table('players_online')->insert(['player_id' => 3]);
            $second = $reader->read($source, $first->nextCursor, 1);
            $this->assertSame('Beta', $second->characters[0]->character->name);
            $this->assertTrue($second->complete);
            $next = $reader->read($source, null, 10);
            $this->assertSame(['Alpha', 'Gamma'], array_map(fn ($item) => $item->character->name, $next->characters));
        } finally {
            DB::purge('online_reader_test');
            DB::purge('online_mutator_test');
            $admin->statement('DROP DATABASE `'.$databaseName.'`');
            DB::purge('online_admin_test');
            unlink($xml);
        }
    }
}
