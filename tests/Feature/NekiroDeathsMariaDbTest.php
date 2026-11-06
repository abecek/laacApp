<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameDriver\GameDeathsConfiguration;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsDeathSnapshotReader;
use Tests\Support\GameDriver\NekiroDeathSchemaFixture;
use Tests\TestCase;

/** Opt-in source benchmark; creates and drops only its own disposable local database. */
class NekiroDeathsMariaDbTest extends TestCase
{
    public function test_native_windows_on_a_large_nekiro_shaped_fixture(): void
    {
        if (getenv('LAAC_TEST_MARIADB_DEATHS') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_DEATHS=1 for the local MariaDB death snapshot check.');
        }

        $name = 'laac_deaths_test_'.bin2hex(random_bytes(6));
        $settings = [
            'driver' => 'mysql', 'host' => 'app-db', 'port' => 3306,
            'username' => 'root', 'password' => 'root', 'database' => 'mysql',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
        ];
        config()->set('database.connections.deaths_admin_test', $settings);
        $admin = DB::connection('deaths_admin_test');
        $admin->statement('CREATE DATABASE '.$name);
        try {
            $settings['database'] = $name;
            config()->set('database.connections.deaths_source_test', $settings);
            $source = DB::connection('deaths_source_test');
            $this->assertSame($name, $source->getDatabaseName());
            NekiroDeathSchemaFixture::create($source);
            $this->seedSource($source);
            $this->checkWindows($source);
        } finally {
            DB::purge('deaths_source_test');
            $admin->statement('DROP DATABASE '.$name);
            DB::purge('deaths_admin_test');
        }
    }

    /** Measure the actual reader query and PHP iteration, excluding fixture setup. */
    private function checkWindows(Connection $source): void
    {
        $statement = null;
        $source->listen(static function (QueryExecuted $event) use (&$statement): void {
            if (str_starts_with(strtolower($event->sql), 'select') && str_contains($event->sql, 'ranked_deaths')) {
                $statement = $event;
            }
        });
        $started = hrtime(true);
        $read = $global = $oldVictim = 0;
        $reader = new NekiroTfsDeathSnapshotReader;
        foreach ($reader->read($source, 1000, 20, GameDeathsConfiguration::MAXIMUM_SNAPSHOT_ROWS) as $death) {
            $read++;
            $global += (int) $death->inGlobalWindow;
            $oldVictim += (int) ($death->externalCharacterId === '1');
        }
        $elapsed = (hrtime(true) - $started) / 1_000_000;
        $this->assertSame(200_000, $read);
        $this->assertSame(1000, $global);
        $this->assertSame(20, $oldVictim);
        $this->assertInstanceOf(QueryExecuted::class, $statement);
        $plan = $source->select('EXPLAIN '.$statement->sql, $statement->bindings);
        $this->assertNotEmpty($plan);
        fwrite(STDOUT, sprintf(
            "\nDeath snapshot: %d rows, %.0f ms read+map, plan access types: %s\n",
            $read, $elapsed, implode(', ', array_column($plan, 'type')),
        ));
    }

    /** Each victim has 21 deaths; the union retains 20 and does not duplicate the global subset. */
    private function seedSource(Connection $source): void
    {
        foreach (array_chunk(range(0, 209_999), 500) as $numbers) {
            $rows = [];
            foreach ($numbers as $number) {
                $rows[] = [
                    'player_id' => ($number % 10_000) + 1, 'time' => 1760050111 + $number,
                    'level' => 36, 'killed_by' => 'Beholder', 'is_player' => 0,
                ];
            }
            $source->table('player_deaths')->insert($rows);
        }
    }
}
