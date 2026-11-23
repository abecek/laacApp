<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $house_id
 * @property int|null $active_house_id
 * @property string $ownership_key
 * @property string $state
 * @property int $amount
 * @property int $due_at
 * @property int|null $next_attempt_at
 * @property int|null $protected_until
 * @property int $interval_seconds
 * @property int $retry_seconds
 * @property int $grace_seconds
 * @property int $maximum_attempts
 * @property int $maximum_warnings
 * @property int $failures
 * @property string|null $pending_command_id
 * @property-read GameHouse $house
 */
final class HouseRentBill extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    public function getRemainingAutomaticAttempts(): int
    {
        return max(0, $this->maximum_attempts - $this->failures);
    }

    /** @return BelongsTo<GameHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(GameHouse::class);
    }

    /** @return HasMany<HouseRentAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(HouseRentAttempt::class, 'bill_id');
    }
}
