<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\Logging\Abstracts\DomainActivityLogger;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;

final class GameSyncOperationsLogger extends DomainActivityLogger
{
    /** Record a handled resolution failure without serializing the exception or its previous cause. */
    public function driverResolutionFailed(GameDriverOperationException $exception): void
    {
        $this->warning('game_driver.resolution_failed', [
            'failureCategory' => $exception->failureCategory->value,
            'exceptionClass' => $exception::class,
        ]);
    }

    public function started(int $runId, string $driverKey, GameSyncDataset $dataset, GameSyncMode $mode): void
    {
        $this->info('game_sync.started', [
            'gameSyncRunId' => $runId,
            'driverKey' => $driverKey,
            'dataset' => $dataset->value,
            'mode' => $mode->value,
        ]);
    }

    public function completed(
        int $runId,
        int $read,
        int $created,
        int $updated,
        int $missing,
    ): void {
        $this->info('game_sync.completed', [
            'gameSyncRunId' => $runId,
            'read' => $read,
            'created' => $created,
            'updated' => $updated,
            'missing' => $missing,
        ]);
    }

    public function failed(int $runId, GameDriverFailureCategory $category, string $exceptionClass): void
    {
        $this->error('game_sync.failed', [
            'gameSyncRunId' => $runId,
            'failureCategory' => $category->value,
            'exceptionClass' => $exceptionClass,
        ]);
    }

    protected function channelName(): string
    {
        return 'game_sync_operations';
    }

    protected function loggerName(): string
    {
        return 'GAME_SYNC_OPERATIONS_LOGGER';
    }
}
