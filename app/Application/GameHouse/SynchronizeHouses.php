<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\GameSyncRunRecorder;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameHouse\Contracts\GameHouseReaderInterface;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class SynchronizeHouses
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private HouseConfiguration $configuration,
        private GameSyncLock $locks,
        private GameSyncRunRecorder $runs,
        private ValidateHouseSnapshot $validator,
        private HouseProjection $projection,
        private DatabaseManager $database,
    ) {}

    /**
     * Validate a complete observation before publishing; visibility and write mode never gate source reads.
     *
     * @throws QueryException If recording a failure is itself unavailable.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function synchronize(bool $dryRun = false): GameSyncResultData
    {
        $lock = $this->locks->acquire(GameSyncDataset::Houses);
        if ($lock === null) {
            return new GameSyncResultData(GameSyncStatus::Failed, 'Another house synchronization is running.');
        }
        $run = null;
        try {
            $driver = $this->drivers->resolve();
            $scope = $this->configuration->getScope();
            $maximum = $this->configuration->getIntegerConfigValue('maximum_rows');
            $run = $dryRun ? null : $this->runs->start($scope['server_key'], $driver->descriptor(),
                GameSyncDataset::Houses, GameSyncMode::Snapshot, null);
            if (! $driver instanceof GameHouseReaderInterface) {
                throw new RuntimeException('The active profile does not support house snapshots.');
            }
            $snapshot = $driver->readHouses($maximum);
            $this->validator->validate($snapshot, $maximum);
            $result = new GameSyncResultData(GameSyncStatus::Completed,
                $dryRun ? 'House dry run completed.' : 'House data synchronized.', $run?->id,
                read: count($snapshot->houses));
            if ($dryRun) {
                return $result;
            }
            assert($run !== null);
            $this->database->connection('app')->transaction(function () use ($scope, $snapshot, $run, $result): void {
                $this->projection->publish($snapshot, $scope, $run->id);
                $this->runs->complete($run, $result, null);
            });

            return $result;
        } catch (Throwable $exception) {
            report($exception);
            if ($run !== null) {
                $this->runs->fail($run, GameDriverFailureCategory::SourceUnavailable, 0, 0, 0);
            }

            return new GameSyncResultData(GameSyncStatus::Failed,
                'House synchronization failed; the previous publication was preserved.', $run?->id);
        } finally {
            $lock->release();
        }
    }
}
