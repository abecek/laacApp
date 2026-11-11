<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $guild_id
 * @property int|null $active_guild_id
 * @property int|null $user_id
 * @property int|null $admin_id
 * @property string $action
 * @property string $mode
 * @property string $state
 * @property string $expected_owner
 * @property string|null $target_id
 * @property string|null $event_key
 * @property array<string, mixed> $evidence
 * @property string|null $reason
 * @property Carbon|null $due_at
 * @property string|null $bridge_operation_id
 * @property string|null $result_code
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class GuildLifecycleOperation extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['guild_id' => 'integer', 'active_guild_id' => 'integer', 'user_id' => 'integer',
            'admin_id' => 'integer', 'evidence' => 'array', 'due_at' => 'datetime'];
    }
}
