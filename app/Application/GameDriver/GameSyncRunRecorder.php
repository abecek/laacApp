<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Data\GameSyncResultData;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use App\Models\GameDriver\GameSyncRun;
use App\Support\Correlation\CorrelationContext;

final readonly class GameSyncRunRecorder
{
    public function __construct(private CorrelationContext $correlationContext) {}

    /** Start a durable, sanitized run before reading any engine-owned records. */
    public function start(
        string $serverKey,
        GameDriverDescriptor $driver,
        GameSyncDataset $dataset,
        GameSyncMode $mode,
        ?GameSyncCursorData $cursor,
    ): GameSyncRun {
        return GameSyncRun::query()->create([
            'server_key' => $serverKey,
            'driver_key' => $driver->key,
            'driver_profile' => $driver->profile,
            'dataset' => $dataset,
            'mode' => $mode,
            'status' => GameSyncStatus::Running,
            'cursor_before' => $cursor?->value,
            'correlation_id' => $this->correlationContext->correlationId(),
            'started_at' => now(),
        ]);
    }

    public function complete(
        GameSyncRun $run,
        GameSyncResultData $result,
        ?GameSyncCursorData $cursor,
    ): void {
        $run->forceFill([
            'status' => GameSyncStatus::Completed,
            'cursor_after' => $cursor?->value,
            'items_read' => $result->read,
            'items_created' => $result->created,
            'items_updated' => $result->updated,
            'items_missing' => $result->missing,
            'completed_at' => now(),
        ])->save();
    }

    public function fail(
        GameSyncRun $run,
        GameDriverFailureCategory $category,
        int $read,
        int $created,
        int $updated,
    ): void {
        $run->forceFill([
            'status' => GameSyncStatus::Failed,
            'failure_category' => $category,
            'items_read' => $read,
            'items_created' => $created,
            'items_updated' => $updated,
            'completed_at' => now(),
        ])->save();
    }
}
