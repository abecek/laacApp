<?php

declare(strict_types=1);

namespace App\Models\GameBridge;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property int|null $user_id
 * @property string $operation
 * @property string $payload
 * @property string $payload_hash
 * @property string $state
 * @property string|null $result_code
 * @property array<array-key, mixed>|null $result_payload
 * @property string|null $last_error
 * @property int $expires_at
 * @property Carbon $created_at
 * @property Carbon|null $checked_at
 * @property Carbon|null $finalized_at
 */
final class GameBridgeOperation extends Model
{
    protected $connection = 'app';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** Preserve serialized payload bytes; recoding JSON could change an immutable command's fingerprint. */
    protected function casts(): array
    {
        return ['expires_at' => 'integer', 'user_id' => 'integer', 'result_payload' => 'array',
            'checked_at' => 'datetime', 'finalized_at' => 'datetime'];
    }
}
