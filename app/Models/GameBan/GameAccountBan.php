<?php

declare(strict_types=1);

namespace App\Models\GameBan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_account_id
 * @property string $reason
 * @property string|null $moderator_name
 * @property-read string|null $laac_moderator_name
 * @property-read int|null $laac_imposition_operation_id
 * @property-read GameAccountBanOperation|null $laacImposition
 * @property int $banned_at
 * @property int $expires_at
 * @property string $source_fingerprint
 * @property Carbon $observed_at
 * @property-read string|null $portal_nickname
 * @property-read int|null $portal_user_id
 */
final class GameAccountBan extends Model
{
    protected $connection = 'app';

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<GameAccountBanOperation, $this> */
    public function laacImposition(): BelongsTo
    {
        return $this->belongsTo(GameAccountBanOperation::class, 'laac_imposition_operation_id');
    }

    protected function casts(): array
    {
        return [
            'banned_at' => 'integer', 'expires_at' => 'integer', 'observed_at' => 'datetime',
            'laac_imposition_operation_id' => 'integer',
        ];
    }
}
