<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameCharacter\Online\PublicOnlineHistory;
use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\Contracts\GameOnlineSnapshotReaderInterface;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverCapability;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameDriver\GameSyncRun;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\DatabaseManager;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class SynchronizeGameOnlineSnapshot
{
    /**
     * Keep source, projection, journal, and history dependencies explicit for atomic publication.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function __construct(
        private ResolveActiveGameDriver $driverResolver,
        private GameDriverConfiguration $configuration,
        private GameOnlineProjectionWriterInterface $projection,
        private GameSyncRunRecorder $runs,
        private GameSyncCheckpointRepository $checkpoints,
        private GameSyncLock $syncLock,
        private GameOnlineSnapshotConsumer $consumer,
        private GameSyncOperationsLogger $logger,
        private DatabaseManager $database,
        private PublicOnlineHistory $history,
    ) {}

    /**
     * Preview and publication share source validation and locking to prevent divergent dry-run behavior.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function synchronize(bool $dryRun = false): GameSyncResultData
    {
        try {
            $driver = $this->driverResolver->resolve();
            $reader = $this->reader($driver);
        } catch (GameDriverOperationException $exception) {
            return $this->earlyFailure($exception->failureCategory, $exception->getMessage());
        }

        $lock = $this->syncLock->acquire(GameSyncDataset::Online);

        if (! $lock instanceof Lock) {
            return $this->earlyFailure(
                GameDriverFailureCategory::LockUnavailable,
                'Another online snapshot synchronization is already running.',
            );
        }

        try {
            return $dryRun ? $this->preview($reader) : $this->runLocked($driver, $reader);
        } finally {
            $lock->release();
        }
    }

    private function runLocked(
        GameDriverInterface $driver,
        GameOnlineSnapshotReaderInterface $reader,
    ): GameSyncResultData {
        $run = $this->runs->start(
            $this->configuration->serverKey(),
            $driver->descriptor(),
            GameSyncDataset::Online,
            GameSyncMode::Snapshot,
            null,
        );
        $context = $this->context($run, $driver);
        try {
            $this->logger->started(
                $run->id, $driver->descriptor()->key, GameSyncDataset::Online, GameSyncMode::Snapshot,
            );
        } catch (Throwable) {
            // Observability cannot prevent a journaled operation from progressing.
        }
        $projectionStarted = false;
        $read = $created = $updated = 0;

        try {
            $this->projection->beginSnapshot($context);
            $projectionStarted = true;
            $cursor = $this->consumer->consume($reader, $context, $read, $created, $updated);
            $missing = $this->publish($run, $context, $cursor, $read, $created, $updated);
            try {
                $this->logger->completed($run->id, $read, $created, $updated, $missing);
            } catch (Throwable) {
                // The app transaction has committed; a logging failure cannot turn success into failure.
            }

            return $this->success($run->id, $read, $created, $updated, $missing);
        } catch (Throwable $exception) {
            if ($projectionStarted) {
                $this->abortSafely($context);
            }

            return $this->recordFailure($run, $exception, $read, $created, $updated);
        }
    }

    private function publish(
        GameSyncRun $run,
        GameSyncContextData $context,
        ?GameSyncCursorData $cursor,
        int $read,
        int $created,
        int $updated,
    ): int {
        return $this->database->connection('app')->transaction(function () use (
            $run,
            $context,
            $cursor,
            $read,
            $created,
            $updated,
        ): int {
            $missing = $this->projection->publishSnapshot($context);
            $this->history->record($context, $run->started_at);
            $result = $this->success($run->id, $read, $created, $updated, $missing);
            $this->checkpoints->recordSuccess($context, $cursor);
            $this->runs->complete($run, $result, $cursor);

            return $missing;
        });
    }

    /** Validate exactly the same stream under the dataset lock without persistence side effects. */
    private function preview(GameOnlineSnapshotReaderInterface $reader): GameSyncResultData
    {
        $read = $created = $updated = 0;

        try {
            $this->consumer->consume($reader, null, $read, $created, $updated);

            return new GameSyncResultData(
                GameSyncStatus::Completed, 'Online snapshot dry run completed; no data was written.', read: $read,
            );
        } catch (Throwable $exception) {
            return $this->earlyFailure(
                $exception instanceof GameDriverOperationException
                    ? $exception->failureCategory : GameDriverFailureCategory::Unexpected,
                'Online snapshot dry run failed; no data was written.',
            );
        }
    }

    private function reader(GameDriverInterface $driver): GameOnlineSnapshotReaderInterface
    {
        if ($driver->descriptor()->key === 'null') {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverDisabled,
                'Game driver integration is disabled.',
            );
        }

        if (! $driver->descriptor()->supports(GameDriverCapability::OnlineSnapshotRead)) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::CapabilityNotSupported,
                'The configured game driver does not support online snapshots.',
            );
        }

        if (! $driver instanceof GameOnlineSnapshotReaderInterface) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::DriverApiIncompatible,
                'The game driver capability declaration does not match its implemented interfaces.',
            );
        }

        return $driver;
    }

    private function context(GameSyncRun $run, GameDriverInterface $driver): GameSyncContextData
    {
        $descriptor = $driver->descriptor();

        return new GameSyncContextData(
            $run->id,
            $this->configuration->serverKey(),
            $descriptor->key,
            $descriptor->profile,
            GameSyncDataset::Online,
            GameSyncMode::Snapshot,
        );
    }

    private function success(int $runId, int $read, int $created, int $updated, int $missing): GameSyncResultData
    {
        return new GameSyncResultData(
            GameSyncStatus::Completed,
            'Online snapshot synchronization completed.',
            $runId,
            read: $read,
            created: $created,
            updated: $updated,
            missing: $missing,
        );
    }

    private function earlyFailure(GameDriverFailureCategory $category, string $message): GameSyncResultData
    {
        return new GameSyncResultData(GameSyncStatus::Failed, $message, failureCategory: $category);
    }

    private function abortSafely(GameSyncContextData $context): void
    {
        try {
            $this->projection->abortSnapshot($context);
        } catch (Throwable) {
            // The original synchronization failure remains authoritative; projection cleanup is best effort.
        }
    }

    private function recordFailure(
        GameSyncRun $run,
        Throwable $exception,
        int $read,
        int $created,
        int $updated,
    ): GameSyncResultData {
        $category = $exception instanceof GameDriverOperationException
            ? $exception->failureCategory
            : GameDriverFailureCategory::Unexpected;
        $this->runs->fail($run, $category, $read, $created, $updated);
        try {
            $this->logger->failed($run->id, $category, $exception::class);
        } catch (Throwable) {
            // Preserve the recorded failure category when the log sink is unavailable.
        }

        return new GameSyncResultData(
            GameSyncStatus::Failed,
            $exception instanceof GameDriverOperationException
                ? $exception->getMessage()
                : 'Online snapshot synchronization failed unexpectedly.',
            $run->id,
            $category,
            $read,
            $created,
            $updated,
        );
    }
}
