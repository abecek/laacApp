<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_id
 * @property array<string, mixed> $data
 * @property int $last_sync_run_id
 * @property Carbon $observed_at
 * @property Carbon|null $source_missing_at
 * @property string $guild_id
 * @property string $target_guild_id
 * @property string $war_id
 * @property int $occurred_at
 * @property-read int|null $killer_public_user_id Current linked owner selected by the admin kill listing.
 * @property-read int|null $target_public_user_id Current linked owner selected by the admin kill listing.
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class GameGuildWarKill extends Model
{
    protected $connection = 'app';

    protected $table = 'game_guild_war_kills';

    protected $guarded = [];

    /** Cast persistence fields without embedding guild authorization or source behavior in models. */
    protected function casts(): array
    {
        return ['data' => 'array', 'source_missing_at' => 'datetime', 'observed_at' => 'datetime',
            'killer_public_user_id' => 'integer', 'target_public_user_id' => 'integer'];
    }
}
