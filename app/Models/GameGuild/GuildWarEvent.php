<?php

declare(strict_types=1);

namespace App\Models\GameGuild;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read User|null $user
 * @property-read AdminUser|null $admin
 * @property array<string, mixed> $data
 * @property-read GuildWarAgreement|null $agreement
 */
final class GuildWarEvent extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** Historical events retain their participant context even when the agreement is archived.
     * @return BelongsTo<GuildWarAgreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(GuildWarAgreement::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_id');
    }

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
