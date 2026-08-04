<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use App\Domain\GameDriver\GameSyncDataset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Last safely published cursor and timing state for one server dataset.
 *
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property GameSyncDataset $dataset
 * @property string|null $cursor
 * @property int $last_run_id
 * @property Carbon $last_successful_sync_at
 * @property Carbon|null $last_full_sync_at
 * @property Carbon|null $last_snapshot_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GameSyncCheckpoint extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'server_key',
        'driver_key',
        'driver_profile',
        'dataset',
        'cursor',
        'last_run_id',
        'last_successful_sync_at',
        'last_full_sync_at',
        'last_snapshot_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dataset' => GameSyncDataset::class,
            'last_run_id' => 'integer',
            'last_successful_sync_at' => 'datetime',
            'last_full_sync_at' => 'datetime',
            'last_snapshot_at' => 'datetime',
        ];
    }
}
