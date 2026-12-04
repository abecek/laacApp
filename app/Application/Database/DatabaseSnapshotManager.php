<?php

declare(strict_types=1);

namespace App\Application\Database;

use App\Infrastructure\Settings\SettingsStore;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\ConfigurationUrlParser;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;

/** Create, enumerate, and restore local logical snapshots of configured MariaDB databases. */
final readonly class DatabaseSnapshotManager
{
    private const string APP_FILE = 'app.sql';

    private const string GAME_FILE = 'game.sql';

    private const string MANIFEST_FILE = 'manifest.json';

    public function __construct(
        private Repository $config,
        private Filesystem $files,
        private DatabaseSnapshotProcessRunnerInterface $runner,
    ) {}

    /**
     * Create a new immutable snapshot directory and return its resolved name.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The CLI flags select which data the snapshot includes.
     */
    public function dump(?string $requestedName, bool $withGameDatabase, bool $withConfig = false): string
    {
        $this->ensureGameDatabaseIsAllowed($withGameDatabase);
        $name = $this->validatedName($requestedName ?? Carbon::now()->format('Ymd-His'));
        $directory = $this->snapshotDirectory($name);

        if ($this->files->exists($directory)) {
            throw new InvalidArgumentException("Snapshot [{$name}] already exists.");
        }

        $this->ensureRootExists();
        $this->files->makeDirectory($directory, 0700);

        try {
            $this->runner->dump(
                $this->connection('app'),
                $directory.'/'.self::APP_FILE,
                $withConfig ? [] : [SettingsStore::DEFAULTS, SettingsStore::OVERRIDES],
            );

            if ($withGameDatabase) {
                $this->runner->dump($this->connection('game'), $directory.'/'.self::GAME_FILE);
            }

            $this->writeManifest($directory, $name, $withGameDatabase, $withConfig);
            $this->protectSnapshotFiles($directory);
        } catch (Throwable $exception) {
            $this->files->deleteDirectory($directory);

            throw $exception;
        }

        return $name;
    }

    /**
     * Restore the game database first, when requested, then replace the application database.
     *
     * There is no distributed transaction across the two servers. Restoring the game side first prevents an
     * authorization failure there from changing the application database, but operators still need both dumps.
     */
    public function restore(string $requestedName, bool $withGameDatabase): void
    {
        $this->ensureGameDatabaseIsAllowed($withGameDatabase);
        $name = $this->validatedName($requestedName);
        $directory = $this->snapshotDirectory($name);
        $appFile = $this->requiredSnapshotFile($directory, self::APP_FILE);

        if ($withGameDatabase) {
            $this->runner->restore(
                $this->connection('game'),
                $this->requiredSnapshotFile($directory, self::GAME_FILE),
            );
        }

        $this->runner->restore($this->connection('app'), $appFile);
    }

    /** @return list<array{name: string, app: bool, game: bool, createdAt: string}> */
    public function snapshots(): array
    {
        $root = $this->root();

        if (! $this->files->isDirectory($root)) {
            return [];
        }

        $snapshots = [];

        foreach ($this->files->directories($root) as $directory) {
            $name = basename($directory);

            if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/', $name)) {
                continue;
            }

            $snapshots[] = [
                'name' => $name,
                'app' => $this->files->isFile($directory.'/'.self::APP_FILE),
                'game' => $this->files->isFile($directory.'/'.self::GAME_FILE),
                'createdAt' => Carbon::createFromTimestamp($this->files->lastModified($directory))->toDateTimeString(),
            ];
        }

        usort($snapshots, static fn (array $left, array $right): int => $right['name'] <=> $left['name']);

        return $snapshots;
    }

    public function root(): string
    {
        $path = $this->config->get('database-snapshots.path');

        if (! is_string($path) || trim($path) === '') {
            throw new RuntimeException('The database snapshot path is not configured.');
        }

        return rtrim($path, DIRECTORY_SEPARATOR);
    }

    private function ensureGameDatabaseIsAllowed(bool $withGameDatabase): void
    {
        if ($withGameDatabase && $this->config->get('app.env') !== 'local') {
            throw new RuntimeException('The --with-game-db option is available only when APP_ENV is local.');
        }
    }

    private function validatedName(string $name): string
    {
        if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/', $name)) {
            throw new InvalidArgumentException(
                'Snapshot names must contain only letters, numbers, dots, underscores, and dashes.',
            );
        }

        return $name;
    }

    private function snapshotDirectory(string $name): string
    {
        return $this->root().DIRECTORY_SEPARATOR.$name;
    }

    private function ensureRootExists(): void
    {
        $root = $this->root();

        if (! $this->files->isDirectory($root)) {
            $this->files->makeDirectory($root, 0700, true);
        }
    }

    private function requiredSnapshotFile(string $directory, string $file): string
    {
        $path = $directory.DIRECTORY_SEPARATOR.$file;

        if (! $this->files->isFile($path) || is_link($path)) {
            throw new InvalidArgumentException("Snapshot file [{$file}] is missing or unsafe.");
        }

        return $path;
    }

    /** Resolve URL-based connection settings and reject databases unsupported by the logical backup tool. */
    private function connection(string $name): DatabaseSnapshotConnection
    {
        $configured = $this->config->get("database.connections.{$name}");

        if (! is_array($configured)) {
            throw new RuntimeException("Database connection [{$name}] is not configured.");
        }

        /** @var array<string, mixed> $values */
        $values = (new ConfigurationUrlParser)->parseConfiguration($configured);
        $driver = $values['driver'] ?? null;

        if (! in_array($driver, ['mariadb', 'mysql'], true)) {
            throw new RuntimeException("Database connection [{$name}] must use MariaDB or MySQL.");
        }

        return new DatabaseSnapshotConnection(
            name: $name,
            host: $this->requiredStringValue($values, 'host'),
            port: $this->integerValue($values, 'port'),
            database: $this->requiredStringValue($values, 'database'),
            username: $this->requiredStringValue($values, 'username'),
            password: $this->optionalStringValue($values, 'password'),
            socket: $this->optionalStringValue($values, 'unix_socket'),
            charset: $this->requiredStringValue($values, 'charset'),
        );
    }

    /** @param array<string, mixed> $values */
    private function requiredStringValue(array $values, string $key): string
    {
        $value = $values[$key] ?? '';

        if (! is_scalar($value) || trim((string) $value) === '') {
            throw new RuntimeException("Database connection setting [{$key}] is invalid.");
        }

        return (string) $value;
    }

    /** @param array<string, mixed> $values */
    private function optionalStringValue(array $values, string $key): string
    {
        $value = $values[$key] ?? '';

        if (! is_scalar($value)) {
            throw new RuntimeException("Database connection setting [{$key}] is invalid.");
        }

        return (string) $value;
    }

    /** @param array<string, mixed> $values */
    private function integerValue(array $values, string $key): int
    {
        $value = filter_var($values[$key] ?? null, FILTER_VALIDATE_INT);

        if (! is_int($value) || $value < 1 || $value > 65535) {
            throw new RuntimeException("Database connection setting [{$key}] is invalid.");
        }

        return $value;
    }

    /** Write non-secret provenance only; connection hosts, usernames, and database names are excluded. */
    private function writeManifest(string $directory, string $name, bool $withGameDatabase, bool $withConfig): void
    {
        try {
            $manifest = json_encode([
                'format' => 1,
                'name' => $name,
                'created_at' => Carbon::now()->toIso8601String(),
                'app_environment' => $this->config->get('app.env'),
                'includes_config' => $withConfig,
                'files' => $withGameDatabase ? [self::APP_FILE, self::GAME_FILE] : [self::APP_FILE],
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to encode the database snapshot manifest.', 0, $exception);
        }

        $this->files->put($directory.'/'.self::MANIFEST_FILE, $manifest.PHP_EOL);
    }

    private function protectSnapshotFiles(string $directory): void
    {
        foreach ($this->files->files($directory) as $file) {
            chmod($file->getPathname(), 0600);
        }
    }
}
