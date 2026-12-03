<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Database\DatabaseSnapshotConnection;
use App\Application\Database\DatabaseSnapshotProcessRunnerInterface;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseSnapshotCommandTest extends TestCase
{
    private string $snapshotRoot;

    private FakeDatabaseSnapshotProcessRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshotRoot = storage_path('framework/testing/database-snapshots-'.Str::uuid());
        config()->set('database-snapshots.path', $this->snapshotRoot);
        config()->set('app.env', 'local');
        config()->set('database.connections.app', $this->connection('app-db', 'laac'));
        config()->set('database.connections.game', $this->connection('game-db', 'tfs'));
        $this->runner = new FakeDatabaseSnapshotProcessRunner;
        $this->app->instance(DatabaseSnapshotProcessRunnerInterface::class, $this->runner);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->snapshotRoot);
        parent::tearDown();
    }

    public function test_dump_creates_an_ignored_app_snapshot_with_a_sanitized_manifest(): void
    {
        $this->artisan('db:snapshot', ['action' => 'dump', 'name' => 'baseline'])
            ->expectsOutputToContain('Created database snapshot [baseline].')
            ->assertSuccessful();

        $this->assertFileExists($this->snapshotRoot.'/baseline/app.sql');
        $this->assertFileDoesNotExist($this->snapshotRoot.'/baseline/game.sql');
        $manifest = file_get_contents($this->snapshotRoot.'/baseline/manifest.json');
        $this->assertIsString($manifest);
        $this->assertStringContainsString('"app.sql"', $manifest);
        $this->assertStringNotContainsString('secret-password', $manifest);
        $this->assertFalse(json_decode($manifest, true, flags: JSON_THROW_ON_ERROR)['includes_config']);
        $this->assertSame(
            ['application_setting_defaults', 'application_setting_overrides'],
            $this->runner->excludedTables['app'],
        );
        $this->assertSame(['dump:app'], $this->runner->calls);
    }

    public function test_with_config_includes_the_settings_tables_in_the_app_dump(): void
    {
        $this->artisan('db:snapshot', [
            'action' => 'dump',
            'name' => 'with-settings',
            '--with-config' => true,
        ])->assertSuccessful();

        $this->assertSame(['app' => []], $this->runner->excludedTables);
        $manifest = file_get_contents($this->snapshotRoot.'/with-settings/manifest.json');
        $this->assertIsString($manifest);
        $this->assertTrue(json_decode($manifest, true, flags: JSON_THROW_ON_ERROR)['includes_config']);
    }

    public function test_with_game_database_dumps_and_restores_both_databases_in_safe_order(): void
    {
        $this->artisan('db:snapshot', [
            'action' => 'dump',
            'name' => 'both-databases',
            '--with-game-db' => true,
        ])->assertSuccessful();

        $this->assertFileExists($this->snapshotRoot.'/both-databases/game.sql');
        $this->assertSame([], $this->runner->excludedTables['game']);
        $this->assertContains('application_setting_overrides', $this->runner->excludedTables['app']);
        $this->runner->calls = [];

        $this->artisan('db:snapshot', [
            'action' => 'restore',
            'name' => 'both-databases',
            '--with-game-db' => true,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertSame(['restore:game', 'restore:app'], $this->runner->calls);
    }

    public function test_with_game_database_is_rejected_outside_local_environment_before_any_dump(): void
    {
        config()->set('app.env', 'production');

        $this->artisan('db:snapshot', [
            'action' => 'dump',
            'name' => 'unsafe',
            '--with-game-db' => true,
        ])
            ->expectsOutputToContain('available only when APP_ENV is local')
            ->assertFailed();

        $this->assertSame([], $this->runner->calls);
        $this->assertDirectoryDoesNotExist($this->snapshotRoot.'/unsafe');
    }

    public function test_invalid_name_cannot_escape_the_snapshot_directory(): void
    {
        $this->artisan('db:snapshot', ['action' => 'dump', 'name' => '../outside'])
            ->expectsOutputToContain('Snapshot names must contain only')
            ->assertFailed();

        $this->assertSame([], $this->runner->calls);
    }

    public function test_restore_requires_confirmation_unless_force_is_used(): void
    {
        $this->artisan('db:snapshot', ['action' => 'dump', 'name' => 'confirm-me'])->assertSuccessful();
        $this->runner->calls = [];

        $this->artisan('db:snapshot', ['action' => 'restore', 'name' => 'confirm-me'])
            ->expectsConfirmation(
                'Restore [confirm-me] into the application database? Current data will be replaced.',
                'no',
            )
            ->expectsOutputToContain('Database restore cancelled.')
            ->assertSuccessful();

        $this->assertSame([], $this->runner->calls);
    }

    /** @return array<string, int|string> */
    private function connection(string $host, string $database): array
    {
        return [
            'driver' => 'mariadb',
            'host' => $host,
            'port' => 3306,
            'database' => $database,
            'username' => 'snapshot-user',
            'password' => 'secret-password',
            'unix_socket' => '',
            'charset' => 'utf8mb4',
        ];
    }
}

final class FakeDatabaseSnapshotProcessRunner implements DatabaseSnapshotProcessRunnerInterface
{
    /** @var list<string> */
    public array $calls = [];

    /** @var array<string, list<string>> */
    public array $excludedTables = [];

    public function dump(DatabaseSnapshotConnection $connection, string $destination, array $excludedTables = []): void
    {
        $this->calls[] = 'dump:'.$connection->name;
        $this->excludedTables[$connection->name] = $excludedTables;
        file_put_contents($destination, '-- synthetic '.$connection->name.' snapshot'.PHP_EOL);
    }

    public function restore(DatabaseSnapshotConnection $connection, string $source): void
    {
        $this->calls[] = 'restore:'.$connection->name;
    }
}
