<?php

declare(strict_types=1);

namespace App\Models\GameBan;

use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBan\GameBanAction;
use App\Models\AdminUser;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $external_account_id
 * @property int $user_id
 * @property int $link_id
 * @property GameBanAction $action
 * @property string $state
 * @property string|null $before_fingerprint
 * @property string|null $after_fingerprint
 * @property string $identity_fingerprint
 * @property PublicUserStatus $previous_status
 * @property int $session_version
 * @property string $change_reason
 * @property int|null $before_expires_at
 * @property int|null $after_expires_at
 * @property int|null $banned_at
 * @property string|null $admin_display_name
 * @property string|null $bridge_operation_id
 * @property string|null $enforcement_state
 * @property array<string, mixed>|null $enforcement_result
 * @property-read User|null $user
 * @property-read AdminUser|null $admin
 * @property-read UserGameAccountLink|null $gameAccountLink
 */
final class GameAccountBanOperation extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    /** @return BelongsTo<UserGameAccountLink, $this> */
    public function gameAccountLink(): BelongsTo
    {
        return $this->belongsTo(UserGameAccountLink::class, 'link_id');
    }

    protected function casts(): array
    {
        return [
            'action' => GameBanAction::class, 'previous_status' => PublicUserStatus::class,
            'user_id' => 'integer', 'link_id' => 'integer', 'session_version' => 'integer',
            'before_expires_at' => 'integer', 'after_expires_at' => 'integer',
            'banned_at' => 'integer',
            'enforcement_result' => 'array',
        ];
    }
}
