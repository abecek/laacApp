<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $guild_one_id
 * @property int $guild_two_id
 * @property int $user_id
 * @property int|null $accepted_by
 * @property array<string, mixed> $identities
 * @property array<string, mixed> $terms
 * @property string $mode
 * @property string $state
 * @property string|null $external_war_id
 * @property string|null $active_pair
 * @property string|null $bridge_operation_id
 * @property string|null $pending_action
 * @property array<string, mixed>|null $pending_result
 * @property string|null $outcome
 * @property string|null $end_reason
 * @property array<string, int>|null $final_score
 * @property int|null $peace_by
 * @property Carbon|null $peace_expires_at
 * @property Carbon $expires_at
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $removal_requested_at
 * @property Carbon|null $deleted_at
 * @property-read GameGuild|null $guildOne
 * @property-read GameGuild|null $guildTwo
 */
final class GuildWarAgreement extends Model
{
    use SoftDeletes;

    protected $connection = 'app';

    protected $guarded = [];

    /** @return BelongsTo<GameGuild, $this> */
    public function guildOne(): BelongsTo
    {
        return $this->belongsTo(GameGuild::class, 'guild_one_id');
    }

    /** @return BelongsTo<GameGuild, $this> */
    public function guildTwo(): BelongsTo
    {
        return $this->belongsTo(GameGuild::class, 'guild_two_id');
    }

    /** @return HasMany<GuildWarEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(GuildWarEvent::class, 'agreement_id');
    }

    protected function casts(): array
    {
        return ['identities' => 'array', 'terms' => 'array', 'pending_result' => 'array', 'final_score' => 'array',
            'guild_one_id' => 'integer', 'guild_two_id' => 'integer', 'user_id' => 'integer',
            'accepted_by' => 'integer', 'peace_by' => 'integer', 'peace_expires_at' => 'datetime',
            'expires_at' => 'datetime', 'scheduled_at' => 'datetime', 'started_at' => 'datetime',
            'ended_at' => 'datetime', 'removal_requested_at' => 'datetime'];
    }
}
