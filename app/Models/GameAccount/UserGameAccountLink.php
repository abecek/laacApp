<?php

declare(strict_types=1);

namespace App\Models\GameAccount;

use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Neutral association between one LAAC identity and an engine-owned account record.
 *
 * @property int $id
 * @property int $user_id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string|null $external_account_id
 * @property GameAccountLinkStatus $status
 * @property bool $credentials_managed
 * @property int|null $premium_ends_at
 * @property Carbon|null $last_reconciled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserGameAccountLink extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'user_id',
        'server_key',
        'driver_key',
        'driver_profile',
        'external_account_id',
        'status',
        'credentials_managed',
        'premium_ends_at',
        'last_reconciled_at',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<GameAccountOperation, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(GameAccountOperation::class, 'game_account_link_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => GameAccountLinkStatus::class,
            'credentials_managed' => 'boolean',
            'premium_ends_at' => 'integer',
            'last_reconciled_at' => 'datetime',
        ];
    }
}
