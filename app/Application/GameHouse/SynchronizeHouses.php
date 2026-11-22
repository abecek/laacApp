<?php

declare(strict_types=1);

namespace App\Application\GameHouse;

use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\GameSyncRunRecorder;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameHouse\Contracts\GameHouseReaderInterface;
use App\Application\GameHouse\Contracts\GuildHouseTransferReader;
use App\Application\GameHouse\Data\HouseSnapshotData;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameBridge\GameBridgeOperation;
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
        return $this->run($dryRun);
    }

    /**
     * Refresh only the houses recorded for an applied guild transfer, using the full catalog's publication lock.
     *
     * @throws QueryException If recording a synchronization failure is itself unavailable.
     */
    public function synchronizeTransfer(GameBridgeOperation $command, int $count): GameSyncResultData
    {
        return $this->run(false, $command, $count);
    }

    /**
     * Validate and publish a complete catalog observation or a bounded subset selected by source evidence.
     *
     * @throws QueryException If recording a synchronization failure is itself unavailable.
     */
    private function run(bool $dryRun, ?GameBridgeOperation $command = null, int $count = 0): GameSyncResultData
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
            $mode = $command === null ? GameSyncMode::Snapshot : GameSyncMode::Delta;
            $run = $dryRun ? null : $this->runs->start($scope['server_key'], $driver->descriptor(),
                GameSyncDataset::Houses, $mode, null);
            $snapshot = $this->getSnapshot($driver, $maximum, $command, $count, $scope);
            $this->validator->validate($snapshot, $maximum);
            $result = new GameSyncResultData(GameSyncStatus::Completed,
                $dryRun ? 'House dry run completed.' : 'House data synchronized.', $run?->id,
                read: count($snapshot->houses));
            if ($dryRun) {
                return $result;
            }
            assert($run !== null);
            $this->database->connection('app')->transaction(function () use (
                $scope, $snapshot, $run, $result, $mode,
            ): void {
                $this->projection->publish($snapshot, $scope, $run->id, $mode);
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

    /**
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     *
     * @throws Throwable If the source capability, receipt count or house observation cannot be verified.
     */
    private function getSnapshot(
        GameDriverInterface $driver,
        int $maximum,
        ?GameBridgeOperation $command,
        int $count,
        array $scope,
    ): HouseSnapshotData {
        if ($command === null && $driver instanceof GameHouseReaderInterface) {
            return $driver->readHouses($maximum);
        }
        if ($command === null || ! $driver instanceof GuildHouseTransferReader) {
            throw new RuntimeException('The active profile lacks the required house reader.');
        }
        if ($command->only(array_keys($scope)) !== $scope) {
            throw new RuntimeException('The guild house transfer belongs to a different game source.');
        }
        if ($count < 1 || $count > $maximum) {
            throw new RuntimeException('The affected house count exceeds the synchronization bounds.');
        }
        $snapshot = $driver->readTransferredGuildHouses($command->id, $count);
        if (count($snapshot->houses) !== $count) {
            throw new RuntimeException('The affected houses do not match the transfer receipt.');
        }

        return $snapshot;
    }
}
