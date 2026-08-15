<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameDriver\GameSyncRun;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class SynchronizeGameCharacters
{
    public function __construct(
        private GameCharacterSynchronizationSource $source,
        private GameDriverConfiguration $configuration,
        private GameCharacterProjectionWriterInterface $projection,
        private GameSyncRunRecorder $runs,
        private GameSyncCheckpointRepository $checkpoints,
        private GameSyncLock $syncLock,
        private GameSyncOperationsLogger $logger,
        private DatabaseManager $database,
    ) {}

    /** Run a complete bulk or delta lifecycle and publish state only after every batch succeeds. */
    public function synchronize(GameSyncMode $mode): GameSyncResultData
    {
        if (! in_array($mode, [GameSyncMode::Bulk, GameSyncMode::Delta], true)) {
            return $this->earlyFailure(
                GameDriverFailureCategory::ConfigurationInvalid,
                'Character synchronization mode must be bulk or delta.',
            );
        }

        try {
            [$driver, $reader] = $this->source->resolveReader($mode);
        } catch (GameDriverOperationException $exception) {
            return $this->earlyFailure($exception->failureCategory, $exception->getMessage());
        }

        $lock = $this->syncLock->acquire(GameSyncDataset::Characters);

        if (! $lock instanceof Lock) {
            return $this->earlyFailure(
                GameDriverFailureCategory::LockUnavailable,
                'Another character synchronization is already running.',
            );
        }

        try {
            return $this->runLocked($driver, $reader, $mode);
        } finally {
            $lock->release();
        }
    }

    private function runLocked(
        GameDriverInterface $driver,
        GameCharacterBulkReaderInterface|GameCharacterDeltaReaderInterface $reader,
        GameSyncMode $mode,
    ): GameSyncResultData {
        try {
            $cursor = $mode === GameSyncMode::Delta
                ? $this->checkpoints->cursor(
                    $this->configuration->serverKey(),
                    $driver->descriptor(),
                    GameSyncDataset::Characters,
                )
                : null;
        } catch (GameDriverOperationException $exception) {
            return $this->earlyFailure($exception->failureCategory, $exception->getMessage());
        }

        $run = $this->runs->start(
            $this->configuration->serverKey(),
            $driver->descriptor(),
            GameSyncDataset::Characters,
            $mode,
            $cursor,
        );
        $context = $this->context($run, $driver, $mode);
        $this->logger->started($run->id, $driver->descriptor()->key, GameSyncDataset::Characters, $mode);
        $projectionStarted = false;
        $read = $created = $updated = 0;

        try {
            $this->projection->begin($context);
            $projectionStarted = true;
            [$cursor, $read, $created, $updated] = $this->source->consume(
                $reader,
                $mode,
                $context,
                $cursor,
                $this->projection,
            );
            $missing = $this->publish($run, $context, $cursor, $read, $created, $updated);
            $this->logger->completed($run->id, $read, $created, $updated, $missing);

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
            $missing = $this->projection->complete($context);
            $result = $this->success($run->id, $read, $created, $updated, $missing);
            $this->checkpoints->recordSuccess($context, $cursor);
            $this->runs->complete($run, $result, $cursor);

            return $missing;
        });
    }

    private function context(
        GameSyncRun $run,
        GameDriverInterface $driver,
        GameSyncMode $mode,
    ): GameSyncContextData {
        $descriptor = $driver->descriptor();

        return new GameSyncContextData(
            $run->id,
            $this->configuration->serverKey(),
            $descriptor->key,
            $descriptor->profile,
            GameSyncDataset::Characters,
            $mode,
        );
    }

    private function success(int $runId, int $read, int $created, int $updated, int $missing): GameSyncResultData
    {
        return new GameSyncResultData(
            GameSyncStatus::Completed,
            'Character synchronization completed.',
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
            $this->projection->abort($context);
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
        $this->logger->failed($run->id, $category, $exception::class);

        return new GameSyncResultData(
            GameSyncStatus::Failed,
            $exception instanceof GameDriverOperationException
                ? $exception->getMessage()
                : 'Character synchronization failed unexpectedly.',
            $run->id,
            $category,
            $read,
            $created,
            $updated,
        );
    }
}
