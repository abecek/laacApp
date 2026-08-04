<?php

declare(strict_types=1);

namespace App\Application\GameDriver;

use App\Application\GameDriver\Data\GameSyncContextData;
use App\Application\GameDriver\Data\GameSyncCursorData;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameDriver\GameDriverDescriptor;
use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Models\GameDriver\GameSyncCheckpoint;

final class GameSyncCheckpointRepository
{
    /** Return a cursor only to the exact driver/profile that published it. */
    public function cursor(
        string $serverKey,
        GameDriverDescriptor $driver,
        GameSyncDataset $dataset,
    ): ?GameSyncCursorData {
        $checkpoint = GameSyncCheckpoint::query()
            ->where('server_key', $serverKey)
            ->where('dataset', $dataset)
            ->first();

        if ($checkpoint === null) {
            return null;
        }

        if ($checkpoint->driver_key !== $driver->key || $checkpoint->driver_profile !== $driver->profile) {
            throw new GameDriverOperationException(
                GameDriverFailureCategory::CheckpointIncompatible,
                'Run a full character synchronization before using delta mode with this driver profile.',
            );
        }

        $value = $checkpoint->cursor;

        return is_string($value) && $value !== '' ? new GameSyncCursorData($value) : null;
    }

    /** Advance state only after a projection has been completely published. */
    public function recordSuccess(
        GameSyncContextData $context,
        ?GameSyncCursorData $cursor,
    ): void {
        $now = now();
        $timing = match ($context->mode) {
            GameSyncMode::Bulk => ['last_full_sync_at' => $now],
            GameSyncMode::Snapshot => ['last_snapshot_at' => $now],
            GameSyncMode::Delta => [],
        };

        GameSyncCheckpoint::query()->updateOrCreate(
            [
                'server_key' => $context->serverKey,
                'dataset' => $context->dataset,
            ],
            [
                'driver_key' => $context->driverKey,
                'driver_profile' => $context->driverProfile,
                'cursor' => $cursor?->value,
                'last_run_id' => $context->runId,
                'last_successful_sync_at' => $now,
                ...$timing,
            ],
        );
    }
}
