<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameDeathSnapshotReaderInterface;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Infrastructure\GameDriver\DatabaseGameDeathProjectionWriter;
use App\Models\GameDriver\GameSyncRun;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class SynchronizeGameDeathSnapshot
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private GameDriverConfiguration $driverConfig,
        private GameSyncLock $locks,
        private GameSyncRunRecorder $runs,
        private GameSyncCheckpointRepository $checkpoints,
        private GameDeathSnapshotConsumer $consumer,
        private DatabaseGameDeathProjectionWriter $projection,
        private DatabaseManager $database,
        private GameSyncOperationsLogger $logger,
    ) {}

    /** Resolve metadata only; never probe the remote game database during schedule registration. */
    public function isSupported(): bool
    {
        try {
            return $this->drivers->resolve() instanceof GameDeathSnapshotReaderInterface;
        } catch (GameDriverOperationException) {
            return false;
        }
    }

    /**
     * Serialize publication and dry runs under the same dataset lock.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function synchronize(bool $dryRun = false): GameSyncResultData
    {
        try {
            $driver = $this->drivers->resolve();
            if (! $driver instanceof GameDeathSnapshotReaderInterface) {
                return $this->failure(GameDriverFailureCategory::CapabilityNotSupported,
                    'The active driver does not support death snapshots.');
            }
            $lock = $this->locks->acquire(GameSyncDataset::Deaths);
            if (! $lock instanceof Lock) {
                return $this->failure(GameDriverFailureCategory::LockUnavailable,
                    'Another death synchronization is already running.');
            }
        } catch (GameDriverOperationException $exception) {
            return $this->failure($exception->failureCategory, $exception->getMessage());
        } catch (Throwable) {
            return $this->failure(GameDriverFailureCategory::Unexpected, 'The death sync lock could not be acquired.');
        }

        try {
            $run = $dryRun ? null : $this->runs->start(
                $this->driverConfig->serverKey(), $driver->descriptor(), GameSyncDataset::Deaths,
                GameSyncMode::Snapshot, null,
            );

            return $this->run($driver, $run);
        } catch (Throwable) {
            return $this->failure(GameDriverFailureCategory::Unexpected, 'The death sync could not be started.');
        } finally {
            $this->bestEffort(fn () => $lock->release());
        }
    }

    /** Failures before commit leave the old projection and checkpoint intact. */
    private function run(GameDeathSnapshotReaderInterface $reader, ?GameSyncRun $run): GameSyncResultData
    {
        $context = $run === null ? null : new GameSyncContextData(
            $run->id, $run->server_key, $run->driver_key, $run->driver_profile,
            GameSyncDataset::Deaths, GameSyncMode::Snapshot,
        );
        if ($context !== null) {
            $this->bestEffort(fn () => $this->logger->started(
                $context->runId, $context->driverKey, $context->dataset, $context->mode,
            ));
        }

        $read = 0;
        try {
            $this->consumer->consume($reader, $context, $read);
            $result = new GameSyncResultData(
                GameSyncStatus::Completed,
                $run === null ? 'Death snapshot dry run completed; no data was written.' : 'Death snapshot published.',
                $run?->id,
                read: $read,
                created: $run === null ? 0 : $read,
            );
            if ($context !== null) {
                $this->publish($context, $run, $result);
            }

            return $result;
        } catch (Throwable $exception) {
            return $this->recordFailure($exception, $context, $run, $read);
        }
    }

    /** Preserve the published checkpoint and sanitize failures from source or app persistence. */
    private function recordFailure(
        Throwable $exception,
        ?GameSyncContextData $context,
        ?GameSyncRun $run,
        int $read,
    ): GameSyncResultData {
        $category = $exception instanceof GameDriverOperationException
            ? $exception->failureCategory : GameDriverFailureCategory::ProjectionFailed;
        if ($context !== null && $run !== null) {
            $this->bestEffort(fn () => $this->projection->clear($context));
            $this->bestEffort(fn () => $this->runs->fail($run, $category, $read, 0, 0));
            $this->bestEffort(fn () => $this->logger->failed($run->id, $category, $exception::class));
        }
        $message = $exception instanceof GameDriverOperationException
            ? $exception->getMessage() : 'The death snapshot could not be synchronized.';

        return $this->failure($category, $message, $read, $run?->id);
    }

    /**
     * Publish the result and run metadata atomically; log only after commit.
     *
     * @throws QueryException When publication or checkpoint persistence fails.
     */
    private function publish(GameSyncContextData $context, GameSyncRun $run, GameSyncResultData $result): void
    {
        $this->database->connection('app')->transaction(function () use ($context, $run, $result): void {
            $this->projection->publish($context);
            $this->checkpoints->recordSuccess($context, null);
            $this->runs->complete($run, $result, null);
        });
        $this->bestEffort(fn () => $this->logger->completed($run->id, $result->read, $result->created, 0, 0));
    }

    /** Cleanup and observability cannot turn a committed snapshot into a failed publication. */
    private function bestEffort(Closure $operation): void
    {
        try {
            $operation();
        } catch (Throwable) {
            // Preserve the outcome of the primary operation.
        }
    }

    private function failure(
        GameDriverFailureCategory $category,
        string $message,
        int $read = 0,
        ?int $runId = null,
    ): GameSyncResultData {
        return new GameSyncResultData(GameSyncStatus::Failed, $message, $runId, $category, read: $read);
    }
}
