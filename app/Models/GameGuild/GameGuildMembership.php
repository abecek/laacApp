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
 * @property string $character_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int|null $joined_at
 * @property string|null $joined_provenance
 * @property int|null $joined_guild_birth
 * @property-read int|null $public_user_id
 * @property-read string|null $public_user_nickname
 */
final class GameGuildMembership extends Model
{
    protected $connection = 'app';

    protected $table = 'game_guild_memberships';

    protected $guarded = [];

    /** Cast persistence fields without embedding guild authorization or source behavior in models. */
    protected function casts(): array
    {
        return ['data' => 'array', 'source_missing_at' => 'datetime', 'observed_at' => 'datetime',
            'joined_at' => 'integer', 'joined_guild_birth' => 'integer'];
    }
}
