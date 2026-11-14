<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Durable presentation intents, independent of confirmed business writes.
 *
 * @property int $id
 * @property int $guild_id
 * @property string $event_key
 * @property int|null $lifecycle_operation_id
 * @property array<string, string> $payload
 * @property array<string, mixed>|null $settings_before
 * @property array<string, mixed>|null $settings_after
 * @property string|null $bridge_operation_id
 * @property Carbon|null $finished_at
 */
final class GuildActivity extends Model
{
    protected $connection = 'app';

    protected $table = 'guild_activity_outbox';

    protected $guarded = [];

    /** Decode the immutable notice snapshot, not live mutable guild settings. */
    protected function casts(): array
    {
        return ['payload' => 'array', 'settings_before' => 'array', 'settings_after' => 'array',
            'finished_at' => 'datetime', 'lifecycle_operation_id' => 'integer'];
    }
}
