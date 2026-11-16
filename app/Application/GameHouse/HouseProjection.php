<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameHouse\Data\HouseSnapshotData;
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
    public function publish(HouseSnapshotData $snapshot, array $scope, int $runId): void
    {
        $table = $this->database->connection('app')->table('game_houses');
        foreach (array_chunk($snapshot->houses, 250) as $chunk) {
            $values = [];
            foreach ($chunk as $row) {
                $values[] = [...$scope, ...$row, 'last_sync_run_id' => $runId,
                    'observed_at' => now(), 'source_missing_at' => null,
                    'created_at' => now(), 'updated_at' => now()];
            }
            $table->upsert($values, [...array_keys($scope), 'external_id'],
                [...array_diff(array_keys($chunk[0]), ['external_id']), 'last_sync_run_id',
                    'observed_at', 'source_missing_at', 'updated_at']);
        }
        $table->where($scope)->where('last_sync_run_id', '!=', $runId)
            ->whereNull('source_missing_at')->update(['source_missing_at' => now(), 'updated_at' => now()]);
    }
}
