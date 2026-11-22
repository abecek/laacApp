<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property int|null $guild_id
 * @property int|null $user_id
 * @property int|null $admin_id
 * @property string $operation_key
 * @property string $action
 * @property string $state
 * @property array<string, mixed> $payload
 * @property string|null $reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read GameGuild|null $guild
 * @property-read User|null $user
 * @property-read AdminUser|null $admin
 */
final class GuildOperation extends Model
{
    protected $connection = 'app';

    protected $table = 'guild_operations';

    protected $guarded = [];

    /** @return BelongsTo<GameGuild, $this> */
    public function guild(): BelongsTo
    {
        return $this->belongsTo(GameGuild::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_id');
    }

    /** Cast persistence fields without embedding guild authorization or source behavior in models. */
    protected function casts(): array
    {
        return ['payload' => 'array', 'user_id' => 'integer', 'admin_id' => 'integer', 'guild_id' => 'integer'];
    }
}
