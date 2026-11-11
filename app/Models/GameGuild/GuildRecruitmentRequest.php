<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $guild_id
 * @property int|null $user_id
 * @property int|null $actor_user_id
 * @property string $character_id
 * @property string $kind
 * @property string $state
 * @property string|null $active_key
 * @property string|null $bridge_operation_id
 * @property string|null $admission_result_code
 * @property string|null $target_account_id
 * @property string|null $superseded_reason
 * @property string|null $superseded_from_state
 * @property int|null $superseded_by_guild_id
 * @property string|null $superseded_guild_name
 * @property string|null $message
 * @property string|null $invited_by_character_id
 * @property string|null $invited_by_character_name
 * @property string|null $cancelled_by_character_id
 * @property string|null $cancelled_by_character_name
 * @property Carbon|null $expires_at
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read GameGuild|null $supersedingGuild
 */
final class GuildRecruitmentRequest extends Model
{
    protected $connection = 'app';

    protected $table = 'guild_recruitment_requests';

    protected $guarded = [];

    /**
     * Resolve only the surviving destination guild, not an archived source incarnation.
     *
     * @return BelongsTo<GameGuild, $this>
     */
    public function supersedingGuild(): BelongsTo
    {
        return $this->belongsTo(GameGuild::class, 'superseded_by_guild_id')->whereNull('source_missing_at')
            ->whereNull('deleted_at');
    }

    /** Cast persistence fields without embedding guild authorization or source behavior in models. */
    protected function casts(): array
    {
        return ['guild_id' => 'integer', 'user_id' => 'integer', 'actor_user_id' => 'integer',
            'superseded_by_guild_id' => 'integer',
            'expires_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
