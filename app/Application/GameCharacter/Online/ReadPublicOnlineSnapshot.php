<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Online;

use App\Application\GameCharacter\Data\PublicOnlineCharacterData;
use App\Application\GameCharacter\Data\PublicOnlineSnapshotData;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameOnlineConfiguration;
use App\Models\GameDriver\GameCharacter;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use PDOException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class ReadPublicOnlineSnapshot
{
    public function __construct(
        private PublicGameWorldRegistry $worlds,
        private PublicOnlineCharacterQuery $characters,
        private GameDriverConfiguration $driver,
        private GameOnlineConfiguration $configuration,
        private DatabaseManager $database,
    ) {}

    /**
     * Read membership and metadata in one app read transaction; never resolve/open a game driver.
     *
     * @throws InvalidArgumentException If page size, page number or public world configuration is invalid.
     * @throws QueryException If the compatible local snapshot cannot be read.
     * @throws PDOException If the read transaction cannot begin, commit or roll back.
     * @throws Throwable If a read transaction lifecycle listener propagates another failure.
     */
    public function list(int $perPage, int $page): PublicOnlineSnapshotData
    {
        if ($page < 1 || ! in_array($perPage, $this->configuration->pageSizeOptions(), true)) {
            throw new InvalidArgumentException('Invalid online pagination.');
        }

        $connection = $this->database->connection('app');

        return $connection->transaction(function () use ($perPage, $page): PublicOnlineSnapshotData {
            $checkpoint = $this->checkpoint();

            if ($checkpoint === null) {
                return new PublicOnlineSnapshotData(new LengthAwarePaginator([], 0, $perPage, $page), null, false);
            }

            $characters = $this->query((int) $checkpoint->last_run_id)
                ->orderBy('game_characters.name_normalized')->orderBy('game_characters.external_character_id')
                ->paginate($perPage, ['game_characters.*'], 'page', $page)
                ->through(static function (GameCharacter $item): PublicOnlineCharacterData {
                    return new PublicOnlineCharacterData($item->name, $item->level, $item->vocation_name);
                });
            $observedAt = new CarbonImmutable($checkpoint->started_at, 'UTC');

            return new PublicOnlineSnapshotData($characters, $observedAt, $this->isStale($observedAt));
        });
    }

    /**
     * Count publicly listed characters in the latest compatible snapshot without loading results.
     *
     * @throws InvalidArgumentException If the configured default world is invalid.
     * @throws QueryException If the local snapshot cannot be queried.
     * @throws PDOException If the count transaction cannot begin, commit or roll back.
     * @throws Throwable If a count transaction lifecycle listener propagates another failure.
     */
    public function latestCount(): ?int
    {
        return $this->database->connection('app')->transaction(function (): ?int {
            $checkpoint = $this->checkpoint();

            return $checkpoint === null ? null : $this->query((int) $checkpoint->last_run_id)->count();
        });
    }

    /**
     * Unknown is distinct from offline when no compatible, fresh snapshot exists.
     *
     * @throws QueryException If the compatible local snapshot cannot be read.
     * @throws InvalidArgumentException If public world configuration is invalid.
     * @throws PDOException If the status transaction cannot begin, commit or roll back.
     * @throws Throwable If a status transaction lifecycle listener propagates another failure.
     */
    public function status(string $externalCharacterId): ?bool
    {
        return $this->database->connection('app')->transaction(function () use ($externalCharacterId): ?bool {
            $checkpoint = $this->checkpoint();

            if ($checkpoint === null || $this->isStale(new CarbonImmutable($checkpoint->started_at, 'UTC'))) {
                return null;
            }

            return $this->query((int) $checkpoint->last_run_id)
                ->where('game_characters.external_character_id', $externalCharacterId)->exists();
        });
    }

    /**
     * Batch public membership checks for guild pages without a per-character checkpoint query.
     *
     * @param  list<string>  $externalIds
     * @return array<array-key, bool>|null Null means unavailable/stale, not offline.
     *
     * @throws QueryException If the compatible local snapshot cannot be read.
     * @throws InvalidArgumentException If public world configuration is invalid.
     * @throws PDOException If the batch status transaction cannot begin, commit or roll back.
     * @throws Throwable If a batch status transaction lifecycle listener propagates another failure.
     */
    public function statuses(array $externalIds): ?array
    {
        return $this->database->connection('app')->transaction(function () use ($externalIds): ?array {
            $checkpoint = $this->checkpoint();
            if ($checkpoint === null || $this->isStale(new CarbonImmutable($checkpoint->started_at, 'UTC'))) {
                return null;
            }
            $statuses = array_fill_keys($externalIds, false);
            $online = $this->query((int) $checkpoint->last_run_id)
                ->whereIn('game_characters.external_character_id', $externalIds)
                ->pluck('game_characters.external_character_id');
            foreach ($online as $id) {
                $statuses[$id] = true;
            }

            return $statuses;
        });
    }

    private function checkpoint(): ?object
    {
        if ($this->driver->activeDriverKey() === 'null') {
            return null;
        }

        return $this->database->connection('app')->table('game_sync_checkpoints as checkpoint')
            ->join('game_sync_runs as run', 'run.id', '=', 'checkpoint.last_run_id')
            ->where('checkpoint.server_key', $this->worlds->default()->serverKey)
            ->where('checkpoint.dataset', 'online')->where('run.dataset', 'online')->where('run.status', 'completed')
            ->where('checkpoint.driver_key', $this->driver->activeDriverKey())
            ->where('checkpoint.driver_profile', $this->driver->profile())
            ->select(['checkpoint.last_run_id', 'run.started_at'])->first();
    }

    /** @return Builder<GameCharacter> */
    private function query(int $runId): Builder
    {
        return $this->characters->forRun(
            $this->worlds->default()->serverKey,
            $this->driver->activeDriverKey(),
            $this->driver->profile(),
            $runId,
        );
    }

    private function isStale(CarbonImmutable $observedAt): bool
    {
        $expiresAt = $observedAt->addSeconds($this->configuration->staleAfterSeconds());

        return $observedAt->isFuture() || $expiresAt->lte(now());
    }
}
