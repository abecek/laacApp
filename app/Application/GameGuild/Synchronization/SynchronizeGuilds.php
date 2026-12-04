<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Synchronization;

use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\GameSyncCheckpointRepository;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\GameSyncRunRecorder;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\GameGuild\Contracts\GameGuildReaderInterface as GuildReader;
use App\Application\GameGuild\Contracts\GameGuildWarReaderInterface as Wars;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\Recruitment\SupersedeGuildRecruitment;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class SynchronizeGuilds
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private GuildConfiguration $configuration,
        private GameSyncLock $locks,
        private GameSyncRunRecorder $runs,
        private GameSyncCheckpointRepository $checkpoints,
        private GuildSnapshotValidator $validator,
        private GuildProjection $projection,
        private DatabaseManager $database,
        private SupersedeGuildRecruitment $recruitment,
    ) {}

    /**
     * Keep public enablement independent from source reads; dry runs perform no projection/journal writes.
     *
     * @throws QueryException If even recording the failed run is unavailable after a handled source failure.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function synchronize(GameSyncDataset $dataset, bool $dryRun = false): GameSyncResultData
    {
        $lock = $this->locks->acquire($dataset);
        if ($lock === null) {
            return new GameSyncResultData(GameSyncStatus::Failed, 'Another guild synchronization is running.');
        }
        $run = null;
        try {
            $driver = $this->drivers->resolve();
            $scope = $this->configuration->scope();
            $maximum = $this->configuration->number('maximum_rows');
            $run = $dryRun ? null : $this->runs->start($scope['server_key'], $driver->descriptor(),
                $dataset, GameSyncMode::Snapshot, null);
            $cutoffs = $this->recruitmentCutoffs($dataset, $scope);
            $snapshot = match (true) {
                $dataset === GameSyncDataset::Guilds && $driver instanceof GuildReader => $driver->readGuilds($maximum),
                $dataset === GameSyncDataset::GuildWars && $driver instanceof Wars => $driver->readGuildWars($maximum),
                default => throw new RuntimeException('The active profile does not support this guild dataset.'),
            };
            $this->validator->validate($snapshot, $dataset->value, $maximum);
            $read = array_sum(array_map('count', $snapshot->datasets));
            if ($dryRun) {
                return new GameSyncResultData(GameSyncStatus::Completed, 'Guild dry run completed.', read: $read);
            }
            assert($run !== null);
            $context = new GameSyncContextData($run->id, $scope['server_key'], $scope['driver_key'],
                $scope['driver_profile'], $dataset, GameSyncMode::Snapshot);
            $result = new GameSyncResultData(GameSyncStatus::Completed,
                'Guild data synchronized.', $run->id, read: $read);
            $this->database->connection('app')->transaction(function () use (
                $snapshot, $context, $run, $result, $scope, $cutoffs
            ): void {
                $this->projection->publish($snapshot, $context);
                $this->recruitment->reconcile($scope, $cutoffs);
                $this->checkpoints->recordSuccess($context, null);
                $this->runs->complete($run, $result, null);
            });

            return $result;
        } catch (Throwable $exception) {
            report($exception);
            if ($run !== null) {
                $this->runs->fail($run, GameDriverFailureCategory::SourceUnavailable, 0, 0, 0);
            }

            return new GameSyncResultData(GameSyncStatus::Failed,
                'Guild synchronization failed; the previous publication was preserved.', $run?->id);
        } finally {
            $lock->release();
        }
    }

    /**
     * A war snapshot is not a new membership observation. Dry-run captures are read-only and never published.
     *
     * @param  array{server_key: string, driver_key: string, driver_profile: string}  $scope
     * @return array<array-key, int>
     *
     * @throws QueryException If pending recruitment cannot be observed before the source read.
     */
    private function recruitmentCutoffs(GameSyncDataset $dataset, array $scope): array
    {
        return $dataset === GameSyncDataset::Guilds ? $this->recruitment->capture($scope) : [];
    }
}
