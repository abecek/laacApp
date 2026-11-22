<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Domain\GameDriver\GameSyncMode;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;

final readonly class HouseProjection
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Publish only source-owned columns in bounded batches; the caller owns the publication transaction.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If a projection batch or missing-source marker cannot be persisted.
     */
    public function publish(
        HouseSnapshotData $snapshot,
        array $scope,
        int $runId,
        GameSyncMode $mode = GameSyncMode::Snapshot,
    ): void {
        $this->publishObservations($snapshot, $scope, $runId);
        if ($mode === GameSyncMode::Snapshot) {
            $this->database->connection('app')->table('game_houses')
                ->where($scope)->where('last_sync_run_id', '!=', $runId)
                ->whereNull('source_missing_at')->update(['source_missing_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Publish only the supplied rows with the same ownership revision guard as a full publication.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws QueryException If an observed house cannot be persisted.
     */
    private function publishObservations(HouseSnapshotData $snapshot, array $scope, int $runId): void
    {
        $table = $this->database->connection('app')->table('game_houses');
        foreach (array_chunk($snapshot->houses, 250) as $chunk) {
            $knownRevisions = (clone $table)->where($scope)
                ->whereIn('external_id', array_column($chunk, 'external_id'))
                ->pluck('ownership_revision', 'external_id');
            $values = [];
            $staleIds = [];
            foreach ($chunk as $row) {
                $previous = $knownRevisions->get($row['external_id']);
                $revision = $row['ownership_revision'] ?? null;
                if ($previous !== null && ($revision === null || strnatcmp($revision, $previous) < 0)) {
                    $staleIds[] = $row['external_id'];

                    continue;
                }
                $values[] = [...$scope, ...$row, 'last_sync_run_id' => $runId,
                    'observed_at' => now(), 'source_missing_at' => null,
                    'created_at' => now(), 'updated_at' => now()];
            }
            if ($staleIds !== []) {
                (clone $table)->where($scope)->whereIn('external_id', $staleIds)
                    ->update(['last_sync_run_id' => $runId]);
            }
            $table->upsert($values, [...array_keys($scope), 'external_id'],
                [...array_diff(array_keys($chunk[0]), ['external_id']), 'last_sync_run_id',
                    'observed_at', 'source_missing_at', 'updated_at']);
        }
    }
}
