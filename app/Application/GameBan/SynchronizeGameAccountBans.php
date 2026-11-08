<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\GameSyncCheckpointRepository;
use App\Application\GameDriver\GameSyncLock;
use App\Application\GameDriver\GameSyncRunRecorder;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class SynchronizeGameAccountBans
{
    public function __construct(
        private ResolveGameBanSource $source,
        private GameBanConfiguration $configuration,
        private GameSyncLock $locks,
        private GameSyncRunRecorder $runs,
        private GameSyncCheckpointRepository $checkpoints,
        private GameBanProjection $projection,
        private RecoverGameBans $recovery,
        private DatabaseManager $database,
        private ImportGameBanHistory $history,
    ) {}

    /**
     * Independently publish all active account bans, then verify incomplete LAAC operations and ended bans.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function synchronize(bool $dryRun): GameSyncResultData
    {
        $lock = $this->locks->acquire(GameSyncDataset::AccountBans);
        if ($lock === null) {
            return new GameSyncResultData(GameSyncStatus::Failed, 'Another account ban operation is running.');
        }
        $run = null;
        try {
            $source = $this->source->resolve();
            $scope = $this->configuration->scope();
            $run = $dryRun ? null : $this->runs->start(
                $scope['server_key'], $source->descriptor(), GameSyncDataset::AccountBans, GameSyncMode::Snapshot, null,
            );
            $observedAt = now()->timestamp;
            $bans = $source->readAccountBans($observedAt, $this->configuration->maximumRows());
            $this->validate($bans, $observedAt);
            $history = $source->readAccountBanHistory($this->configuration->historyMaximumRows());
            $this->history->validate($history);
            $result = new GameSyncResultData(GameSyncStatus::Completed, $dryRun
                ? 'Account ban dry run completed; no data was written.' : 'Account bans synchronized.',
                $run?->id, read: count($bans));
            if ($run !== null) {
                $context = new GameSyncContextData(
                    $run->id, $scope['server_key'], $scope['driver_key'], $scope['driver_profile'],
                    GameSyncDataset::AccountBans, GameSyncMode::Snapshot,
                );
                $this->database->connection('app')->transaction(function () use (
                    $bans, $history, $source, $observedAt, $context, $run, $result,
                ): void {
                    $this->projection->replace($bans, $observedAt);
                    $this->history->import($history, $source);
                    $this->checkpoints->recordSuccess($context, null);
                    $this->runs->complete($run, $result, null);
                });
                $this->recovery->reconcile($source);
            }

            return $result;
        } catch (Throwable) {
            if ($run !== null && $run->refresh()->status !== GameSyncStatus::Completed) {
                $this->runs->fail($run, GameDriverFailureCategory::SourceUnavailable, 0, 0, 0);
            }

            return new GameSyncResultData(
                GameSyncStatus::Failed, 'Ban sync or verification failed; inspect the sync and ban journals.',
                $run?->id,
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * Refuse incomplete or malformed snapshots rather than accidentally publishing an empty ban list.
     *
     * @param  list<GameBanRecord>  $bans
     *
     * @throws GameBanConflictException If the source violates snapshot limits or row invariants.
     */
    private function validate(array $bans, int $observedAt): void
    {
        if (count($bans) > $this->configuration->maximumRows()) {
            throw new GameBanConflictException('The account ban snapshot exceeds its configured limit.');
        }
        $seen = [];
        foreach ($bans as $ban) {
            $this->validateRow($ban, $observedAt);
            if (isset($seen[$ban->accountId])) {
                throw new GameBanConflictException('The source returned a duplicate account ban.');
            }
            $seen[$ban->accountId] = true;
        }
    }

    /** @throws GameBanConflictException If an engine row cannot safely be projected. */
    private function validateRow(GameBanRecord $ban, int $observedAt): void
    {
        if (trim($ban->accountId) === '' || strlen($ban->accountId) > 128 || $ban->bannedAt < 0
            || $ban->expiresAt < 0 || mb_strlen($ban->reason) > 255 || ! $ban->isActiveAt($observedAt)) {
            throw new GameBanConflictException('The source returned an invalid account ban.');
        }
    }
}
