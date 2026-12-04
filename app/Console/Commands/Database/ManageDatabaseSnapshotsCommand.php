<?php

declare(strict_types=1);

namespace App\Console\Commands\Database;

use App\Application\Database\DatabaseSnapshotManager;
use Illuminate\Console\Command;
use Throwable;

final class ManageDatabaseSnapshotsCommand extends Command
{
    protected $signature = 'db:snapshot
        {action : dump, restore, or list}
        {name? : Snapshot name; dump generates a timestamp when omitted}
        {--with-config : Include LAAC System Settings tables in the application dump}
        {--with-game-db : Include the configured game database; allowed only when APP_ENV is local}
        {--force : Restore without an interactive confirmation}';

    protected $description = 'Create, list, or restore ignored local database snapshots.';

    public function handle(DatabaseSnapshotManager $snapshots): int
    {
        $action = strtolower((string) $this->argument('action'));

        try {
            return match ($action) {
                'dump' => $this->dump($snapshots),
                'restore' => $this->restore($snapshots),
                'list' => $this->showList($snapshots),
                default => $this->invalidAction(),
            };
        } catch (Throwable $exception) {
            report($exception);
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function dump(DatabaseSnapshotManager $snapshots): int
    {
        $requestedName = $this->argument('name');
        $name = $snapshots->dump(
            requestedName: is_string($requestedName) ? $requestedName : null,
            withGameDatabase: (bool) $this->option('with-game-db'),
            withConfig: (bool) $this->option('with-config'),
        );

        $this->components->info("Created database snapshot [{$name}].");
        $this->line('Location: '.$snapshots->root().DIRECTORY_SEPARATOR.$name);

        return self::SUCCESS;
    }

    private function restore(DatabaseSnapshotManager $snapshots): int
    {
        $name = $this->argument('name');

        if (! is_string($name) || $name === '') {
            $this->components->error('A snapshot name is required for restore.');

            return self::INVALID;
        }

        $withGameDatabase = (bool) $this->option('with-game-db');
        $scope = $withGameDatabase ? 'the application and game databases' : 'the application database';

        if (! $this->option('force') && ! $this->confirm(
            "Restore [{$name}] into {$scope}? Current data will be replaced.",
        )) {
            $this->components->warn('Database restore cancelled.');

            return self::SUCCESS;
        }

        if ($withGameDatabase) {
            $this->components->warn(
                'The two databases cannot be restored atomically; keep both snapshot files until verification.',
            );
        }

        $snapshots->restore($name, $withGameDatabase);
        $this->components->info("Restored database snapshot [{$name}].");

        return self::SUCCESS;
    }

    private function showList(DatabaseSnapshotManager $snapshots): int
    {
        $rows = array_map(static fn (array $snapshot): array => [
            $snapshot['name'],
            $snapshot['app'] ? 'yes' : 'no',
            $snapshot['game'] ? 'yes' : 'no',
            $snapshot['createdAt'],
        ], $snapshots->snapshots());

        if ($rows === []) {
            $this->components->info('No database snapshots exist.');

            return self::SUCCESS;
        }

        $this->table(['Snapshot', 'App DB', 'Game DB', 'Created'], $rows);

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->components->error('Action must be dump, restore, or list.');

        return self::INVALID;
    }
}
