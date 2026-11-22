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
 * @property string $name
 * @property int|null $name_hold_operation_id
 * @property string $name_normalized
 * @property string $leader_id
 * @property Carbon|null $deleted_at
 * @property Carbon|null $lifecycle_checked_at
 * @property bool $leadership_attention
 * @property int $source_created_at
 * @property string|null $description
 * @property string|null $short_description
 * @property string|null $avatar_path
 * @property string $recruitment_mode
 * @property string $inviter_role
 * @property int $minimum_level
 * @property bool $premium_required
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read string|null $leader_name
 * @property-read int|null $leader_user_id
 * @property-read int $members_total
 * @property-read float|string|null $average_level
 */
final class GameGuild extends Model
{
    protected $connection = 'app';

    protected $table = 'game_guilds';

    protected $guarded = [];

    /** @return HasMany<GuildRecruitmentRequest, $this> */
    public function recruitmentRequests(): HasMany
    {
        return $this->hasMany(GuildRecruitmentRequest::class, 'guild_id');
    }

    /** @return HasMany<GuildOperation, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(GuildOperation::class, 'guild_id');
    }

    /** Source IDs are only unique inside a profile; an archived incarnation must not show its successor's members.
     * @return HasMany<GameGuildMembership, $this>
     */
    public function memberships(): HasMany
    {
        $relation = $this->hasMany(GameGuildMembership::class, 'guild_id', 'external_id')
            ->where('server_key', $this->server_key)->where('driver_key', $this->driver_key)
            ->where('driver_profile', $this->driver_profile)->whereNull('source_missing_at');
        if ($this->source_missing_at !== null) {
            $relation->whereRaw('1 = 0');
        }

        return $relation;
    }

    /** @return HasMany<GameGuildRank, $this> */
    public function ranks(): HasMany
    {
        $relation = $this->hasMany(GameGuildRank::class, 'guild_id', 'external_id')
            ->where('server_key', $this->server_key)->where('driver_key', $this->driver_key)
            ->where('driver_profile', $this->driver_profile)->whereNull('source_missing_at');
        if ($this->source_missing_at !== null) {
            $relation->whereRaw('1 = 0');
        }

        return $relation;
    }

    /** Cast persistence fields without embedding guild authorization or source behavior in models. */
    protected function casts(): array
    {
        return ['data' => 'array', 'source_missing_at' => 'datetime', 'observed_at' => 'datetime',
            'deleted_at' => 'datetime', 'lifecycle_checked_at' => 'datetime', 'leadership_attention' => 'boolean',
            'minimum_level' => 'integer', 'premium_required' => 'boolean', 'source_created_at' => 'integer'];
    }
}
