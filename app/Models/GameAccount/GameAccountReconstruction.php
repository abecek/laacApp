<?php

declare(strict_types=1);

namespace App\Models\GameAccount;

use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One pre-existing engine account awaiting operator-driven reconstruction.
 *
 * The row is not a LAAC identity and carries no credential material. `user_id` and
 * `game_account_link_id` stay null until a player completes the flow through a one-time link.
 *
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_account_id
 * @property string $account_name
 * @property string $account_name_normalized
 * @property string|null $email
 * @property string|null $email_normalized
 * @property bool $privileged
 * @property GameAccountReconstructionStatus $status
 * @property GameAccountReconstructionConflict|null $conflict_reason
 * @property Carbon $imported_at
 * @property Carbon $last_imported_at
 * @property Carbon|null $link_sent_at
 * @property int $link_send_count
 * @property Carbon|null $completed_at
 * @property int|null $user_id
 * @property int|null $game_account_link_id
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by_admin_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GameAccountReconstruction extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'server_key',
        'driver_key',
        'driver_profile',
        'external_account_id',
        'account_name',
        'account_name_normalized',
        'email',
        'email_normalized',
        'privileged',
        'status',
        'conflict_reason',
        'imported_at',
        'last_imported_at',
        'link_sent_at',
        'link_send_count',
        'completed_at',
        'user_id',
        'game_account_link_id',
        'revoked_at',
        'revoked_by_admin_user_id',
    ];

    /** @return HasMany<GameAccountReconstructionToken, $this> */
    public function tokens(): HasMany
    {
        return $this->hasMany(GameAccountReconstructionToken::class, 'reconstruction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<UserGameAccountLink, $this> */
    public function gameAccountLink(): BelongsTo
    {
        return $this->belongsTo(UserGameAccountLink::class, 'game_account_link_id');
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function revokedByAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'revoked_by_admin_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'privileged' => 'boolean',
            'status' => GameAccountReconstructionStatus::class,
            'conflict_reason' => GameAccountReconstructionConflict::class,
            'imported_at' => 'datetime',
            'last_imported_at' => 'datetime',
            'link_sent_at' => 'datetime',
            'link_send_count' => 'integer',
            'completed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
