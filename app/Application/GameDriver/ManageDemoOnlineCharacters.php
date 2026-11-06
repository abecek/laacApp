<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameVocationCatalogInterface;
use App\Application\GameDriver\Data\GameVocationData;
use App\Domain\GameDriver\GameSyncDataset;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use RuntimeException;

/**
 * Coordinate local fixture writes, dataset locks, and the active driver's metadata.
 *
 * TODO(production): Remove this temporary developer fixture tool before a production release.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class ManageDemoOnlineCharacters
{
    private const string PREFIX = 'laac-demo-online:';

    private const string MODE = 'dev_fixture';

    public function __construct(
        private Repository $config,
        private GameDriverConfiguration $driver,
        private GameSyncLock $locks,
        private DatabaseManager $database,
        private GameHighscoreRegistry $highscores,
        private ResolveActiveGameDriver $driverResolver,
    ) {}

    /** Publish an explicitly synthetic snapshot without replacing any real character or membership row. */
    public function generate(int $count): void
    {
        if ($count < 1 || $count > 1000) {
            throw new InvalidArgumentException('Count must be between 1 and 1000.');
        }

        if ($this->driver->activeDriverKey() === 'null') {
            throw new RuntimeException('Configure a game driver before creating demo online characters.');
        }

        $skillKeys = array_values(array_diff(array_column($this->highscores->categories(
            $this->driver->activeDriverKey(),
            $this->driver->profile(),
        ), 'key'), ['level']));

        $this->withLocks(function (Connection $connection) use ($count, $skillKeys): void {
            $vocations = $this->vocationCatalog();
            $this->removeFixtures($connection);
            $runId = $connection->table('game_sync_runs')->insertGetId([
                'server_key' => $this->driver->serverKey(), 'driver_key' => $this->driver->activeDriverKey(),
                'driver_profile' => $this->driver->profile(), 'dataset' => 'online', 'mode' => self::MODE,
                'status' => 'completed', 'started_at' => now('UTC'), 'completed_at' => now('UTC'),
                'items_read' => $count, 'items_created' => $count,
            ]);

            for ($number = 1; $number <= $count; $number++) {
                $vocation = $vocations[($number - 1) % count($vocations)];
                $characterId = $this->insertCharacter($connection, $runId, $number, $vocation);
                $this->insertSkills($connection, $characterId, $number, $skillKeys);
            }

            $connection->table('game_sync_checkpoints')->updateOrInsert([
                'server_key' => $this->driver->serverKey(), 'dataset' => 'online',
            ], [
                'driver_key' => $this->driver->activeDriverKey(), 'driver_profile' => $this->driver->profile(),
                'last_run_id' => $runId, 'cursor' => null, 'last_successful_sync_at' => now('UTC'),
                'last_snapshot_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        });
    }

    /** Delete only the reserved fixture rows; a genuine sync checkpoint is never deleted. */
    public function clear(): void
    {
        $this->withLocks(fn (Connection $connection) => $this->removeFixtures($connection));
    }

    /** Use the real dataset locks so a publication cannot race with fixture creation or cleanup. */
    private function withLocks(Closure $operation): void
    {
        if ($this->config->get('app.env') !== 'local') {
            throw new RuntimeException('Demo online characters are available only when APP_ENV is local.');
        }

        $charactersLock = $this->locks->acquire(GameSyncDataset::Characters);
        if (! $charactersLock instanceof Lock) {
            throw new RuntimeException('Character synchronization is busy; try again later.');
        }

        try {
            $onlineLock = $this->locks->acquire(GameSyncDataset::Online);
            if (! $onlineLock instanceof Lock) {
                throw new RuntimeException('Online synchronization is busy; try again later.');
            }

            try {
                $connection = $this->database->connection('app');
                $connection->transaction(fn () => $operation($connection));
            } finally {
                $onlineLock->release();
            }
        } finally {
            $charactersLock->release();
        }
    }

    /** Keep real membership rows untouched, even when the fixture checkpoint temporarily hides them. */
    private function removeFixtures(Connection $connection): void
    {
        $runs = $connection->table('game_sync_runs')->where('server_key', $this->driver->serverKey())
            ->where('dataset', 'online')->where('mode', self::MODE);
        $connection->table('game_sync_checkpoints')->where('server_key', $this->driver->serverKey())
            ->where('dataset', 'online')->whereIn('last_run_id', (clone $runs)->select('id'))->delete();
        $this->fixtureRows($connection, 'game_online_characters')->delete();
        $characters = $this->fixtureRows($connection, 'game_characters')->where('external_account_id', self::PREFIX);
        $connection->table('game_character_skills')
            ->whereIn('game_character_id', (clone $characters)->select('id'))->delete();
        $characters->delete();
        $runs->delete();
    }

    private function fixtureRows(Connection $connection, string $table): Builder
    {
        return $connection->table($table)->where('server_key', $this->driver->serverKey())
            ->where('external_character_id', 'like', self::PREFIX.'%');
    }

    /** @return non-empty-list<GameVocationData> */
    private function vocationCatalog(): array
    {
        $driver = $this->driverResolver->resolve();
        if (! $driver instanceof GameVocationCatalogInterface) {
            throw new RuntimeException('The active game profile has no vocation catalog for demo characters.');
        }

        $vocations = $driver->vocationCatalog();
        if ($vocations === []) {
            throw new RuntimeException('The active game profile provides no vocations for demo characters.');
        }

        return $vocations;
    }

    /** Insert a fixture with the same source key and public group that synchronization would publish. */
    private function insertCharacter(Connection $connection, int $runId, int $number, GameVocationData $vocation): int
    {
        $externalId = self::PREFIX.$number;
        $name = sprintf('LAAC Demo Online %05d', $number);

        if ($connection->table('game_characters')->where('server_key', $this->driver->serverKey())
            ->where('name_normalized', strtolower($name))->exists()) {
            throw new RuntimeException('A real character already uses a reserved demo name; no data was changed.');
        }

        $characterId = $connection->table('game_characters')->insertGetId([
            'server_key' => $this->driver->serverKey(), 'driver_key' => $this->driver->activeDriverKey(),
            'driver_profile' => $this->driver->profile(), 'external_character_id' => $externalId,
            'external_account_id' => self::PREFIX, 'name' => $name, 'name_normalized' => strtolower($name),
            'level' => 8 + $number, 'experience' => '0', 'vocation_key' => $vocation->sourceKey,
            'vocation_name' => $vocation->name, 'vocation_group_key' => $vocation->groupKey,
            'vocation_group_name' => $vocation->groupName, 'sex_key' => $number % 2 === 0 ? 'male' : 'female',
            'visible' => true, 'privileged' => false, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        $connection->table('game_online_characters')->insert([
            'server_key' => $this->driver->serverKey(), 'external_character_id' => $externalId,
            'observed_at' => now('UTC'), 'visible' => true, 'privileged' => false, 'last_sync_run_id' => $runId,
        ]);

        return $characterId;
    }

    /**
     * Generate repeatable, varied scores without consulting the source database.
     *
     * @param  list<string>  $skillKeys
     */
    private function insertSkills(Connection $connection, int $characterId, int $number, array $skillKeys): void
    {
        $rows = [];
        foreach ($skillKeys as $index => $key) {
            $rows[] = [
                'game_character_id' => $characterId,
                'skill_key' => $key,
                'value' => ($number * (7 + $index * 2) + $index * 11) % 151,
                'progress' => (string) ($number * ($index + 1)),
            ];
        }

        if ($rows !== []) {
            $connection->table('game_character_skills')->insert($rows);
        }
    }
}
