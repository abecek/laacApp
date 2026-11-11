<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $guild_id
 * @property string $bridge_operation_id
 * @property string $character_id
 * @property string $actor_character_id
 * @property string $action
 * @property string $state
 * @property string|null $result_code
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class GuildMemberOperation extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['guild_id' => 'integer'];
    }
}
