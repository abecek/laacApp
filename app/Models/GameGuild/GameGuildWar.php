<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property string $guild_one_id
 * @property string $guild_two_id
 * @property string $state
 * @property string $scoring_policy
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class GameGuildWar extends Model
{
    protected $connection = 'app';

    protected $table = 'game_guild_wars';

    protected $guarded = [];

    /** @return HasMany<GameGuildWarKill, $this> */
    public function kills(): HasMany
    {
        return $this->hasMany(GameGuildWarKill::class, 'war_id', 'external_id')
            ->where('server_key', $this->server_key)->where('driver_key', $this->driver_key)
            ->where('driver_profile', $this->driver_profile)->whereNull('source_missing_at');
    }

    /** Cast persistence fields without embedding guild authorization or source behavior in models. */
    protected function casts(): array
    {
        return ['data' => 'array', 'source_missing_at' => 'datetime', 'observed_at' => 'datetime'];
    }
}
