<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Domain\Auth\PublicTwoFactorResetStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $requested_at
 * @property Carbon $activates_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 */
final class UserTwoFactorResetRequest extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'user_id',
        'status',
        'security_token_hash',
        'requested_at',
        'activates_at',
        'completed_at',
        'cancelled_at',
    ];

    protected $hidden = ['security_token_hash'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PublicTwoFactorResetStatus::class,
            'requested_at' => 'datetime',
            'activates_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
