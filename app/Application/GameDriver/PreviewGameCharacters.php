<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Contracts\GameCharacterBulkReaderInterface;
use App\Application\GameDriver\Contracts\GameCharacterDeltaReaderInterface;
use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Infrastructure\GameDriver\DryRunGameCharacterProjectionWriter;
use Illuminate\Contracts\Cache\Lock;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class PreviewGameCharacters
{
    public function __construct(
        private GameCharacterSynchronizationSource $source,
        private GameDriverConfiguration $configuration,
        private GameSyncCheckpointRepository $checkpoints,
        private GameSyncLock $syncLock,
        private DryRunGameCharacterProjectionWriter $projection,
    ) {}

    /** Read and compare a full lifecycle without creating a run, staging rows, checkpoint, or publication. */
    public function preview(GameSyncMode $mode): GameSyncResultData
    {
        if (! in_array($mode, [GameSyncMode::Bulk, GameSyncMode::Delta], true)) {
            return $this->failure(
                new GameDriverOperationException(
                    GameDriverFailureCategory::ConfigurationInvalid,
                    'Character synchronization mode must be bulk or delta.',
                ),
            );
        }

        try {
            [$driver, $reader] = $this->source->resolveReader($mode);
        } catch (GameDriverOperationException $exception) {
            return $this->failure($exception);
        }

        $lock = $this->syncLock->acquire(GameSyncDataset::Characters);

        if (! $lock instanceof Lock) {
            return $this->failure(new GameDriverOperationException(
                GameDriverFailureCategory::LockUnavailable,
                'Another character synchronization is already running.',
            ));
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
            return $this->failure($exception);
        }

        $context = $this->context($driver, $mode);
        $projectionStarted = false;
        $read = $created = $updated = 0;

        try {
            $this->projection->begin($context);
            $projectionStarted = true;
            [, $read, $created, $updated] = $this->source->consume(
                $reader,
                $mode,
                $context,
                $cursor,
                $this->projection,
            );
            $missing = $this->projection->complete($context);

            return new GameSyncResultData(
                GameSyncStatus::Completed,
                'Dry run completed; no changes were published.',
                read: $read,
                created: $created,
                updated: $updated,
                missing: $missing,
            );
        } catch (Throwable $exception) {
            if ($projectionStarted) {
                $this->abortSafely($context);
            }

            return $this->failure($exception, $read, $created, $updated);
        }
    }

    private function context(GameDriverInterface $driver, GameSyncMode $mode): GameSyncContextData
    {
        $descriptor = $driver->descriptor();

        return new GameSyncContextData(
            0,
            $this->configuration->serverKey(),
            $descriptor->key,
            $descriptor->profile,
            GameSyncDataset::Characters,
            $mode,
        );
    }

    private function abortSafely(GameSyncContextData $context): void
    {
        try {
            $this->projection->abort($context);
        } catch (Throwable) {
            // The original preview failure remains authoritative; in-memory cleanup is best effort.
        }
    }

    private function failure(
        Throwable $exception,
        int $read = 0,
        int $created = 0,
        int $updated = 0,
    ): GameSyncResultData {
        $category = $exception instanceof GameDriverOperationException
            ? $exception->failureCategory
            : GameDriverFailureCategory::Unexpected;

        return new GameSyncResultData(
            GameSyncStatus::Failed,
            $exception instanceof GameDriverOperationException
                ? $exception->getMessage()
                : 'Character synchronization dry run failed unexpectedly.',
            failureCategory: $category,
            read: $read,
            created: $created,
            updated: $updated,
        );
    }
}
