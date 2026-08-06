<?php

declare(strict_types=1);

namespace App\Models\GameAccount;

use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Domain\GameAccount\GameAccountOperationStatus;
use App\Domain\GameAccount\GameAccountOperationType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sanitized journal entry for one cross-database game-account operation.
 *
 * @property int $id
 * @property string $operation_uuid
 * @property string $idempotency_key
 * @property int|null $user_id
 * @property int|null $game_account_link_id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property GameAccountOperationType $operation_type
 * @property GameAccountOperationStatus $status
 * @property string|null $external_account_id
 * @property GameAccountFailureCategory|null $failure_category
 * @property int $attempt_count
 * @property string|null $correlation_id
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 * @property int|null $duration_ms
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GameAccountOperation extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'operation_uuid',
        'idempotency_key',
        'user_id',
        'game_account_link_id',
        'server_key',
        'driver_key',
        'driver_profile',
        'operation_type',
        'status',
        'external_account_id',
        'failure_category',
        'attempt_count',
        'correlation_id',
        'started_at',
        'completed_at',
        'duration_ms',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<UserGameAccountLink, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(UserGameAccountLink::class, 'game_account_link_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'operation_type' => GameAccountOperationType::class,
            'status' => GameAccountOperationStatus::class,
            'failure_category' => GameAccountFailureCategory::class,
            'attempt_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'duration_ms' => 'integer',
        ];
    }
}
