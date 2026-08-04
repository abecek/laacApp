<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;
use App\Domain\GameDriver\GameSyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sanitized lifecycle record for one driver synchronization attempt.
 *
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property GameSyncDataset $dataset
 * @property GameSyncMode $mode
 * @property GameSyncStatus $status
 * @property GameDriverFailureCategory|null $failure_category
 * @property string|null $cursor_before
 * @property string|null $cursor_after
 * @property int $items_read
 * @property int $items_created
 * @property int $items_updated
 * @property int $items_missing
 * @property string|null $correlation_id
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GameSyncRun extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'server_key',
        'driver_key',
        'driver_profile',
        'dataset',
        'mode',
        'status',
        'failure_category',
        'cursor_before',
        'cursor_after',
        'items_read',
        'items_created',
        'items_updated',
        'items_missing',
        'correlation_id',
        'started_at',
        'completed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dataset' => GameSyncDataset::class,
            'mode' => GameSyncMode::class,
            'status' => GameSyncStatus::class,
            'failure_category' => GameDriverFailureCategory::class,
            'items_read' => 'integer',
            'items_created' => 'integer',
            'items_updated' => 'integer',
            'items_missing' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
