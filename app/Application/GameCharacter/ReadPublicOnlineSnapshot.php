<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

use App\Application\GameCharacter\Data\PublicOnlineCharacterData;
use App\Application\GameCharacter\Data\PublicOnlineSnapshotData;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameOnlineConfiguration;
use App\Models\GameDriver\GameCharacter;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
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

    /** Read membership and metadata in one app read transaction; never resolve/open a game driver. */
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
     * @throws QueryException|Throwable If the local snapshot cannot be queried.
     */
    public function latestCount(): ?int
    {
        return $this->database->connection('app')->transaction(function (): ?int {
            $checkpoint = $this->checkpoint();

            return $checkpoint === null ? null : $this->query((int) $checkpoint->last_run_id)->count();
        });
    }

    /** Unknown is distinct from offline when no compatible, fresh snapshot exists. */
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
