<?php

declare(strict_types=1);

namespace App\Models\GameBan;

use App\Domain\Auth\PublicUserStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $external_account_id
 * @property int $user_id
 * @property int $link_id
 * @property PublicUserStatus $previous_status
 * @property int $session_version
 * @property string $identity_fingerprint
 * @property string $source_fingerprint
 * @property string $origin
 * @property string|null $ban_reason
 * @property string|null $moderator_name
 * @property int|null $banned_at
 * @property int|null $expires_at
 * @property Carbon|null $observed_at
 * @property int|null $imposition_operation_id
 * @property-read GameAccountBanOperation|null $imposition
 */
final class GameAccountBanControl extends Model
{
    protected $connection = 'app';

    protected $table = 'game_account_ban_controls';

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<GameAccountBanOperation, $this> */
    public function imposition(): BelongsTo
    {
        return $this->belongsTo(GameAccountBanOperation::class, 'imposition_operation_id');
    }

    protected function casts(): array
    {
        return [
            'previous_status' => PublicUserStatus::class,
            'user_id' => 'integer', 'link_id' => 'integer', 'session_version' => 'integer',
            'banned_at' => 'integer', 'expires_at' => 'integer', 'observed_at' => 'datetime',
            'imposition_operation_id' => 'integer',
        ];
    }
}
