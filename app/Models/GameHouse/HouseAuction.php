<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $house_id
 * @property int|null $active_house_id
 * @property string $state
 * @property array<string, int|bool|string> $terms
 * @property int|null $leading_hold_id
 * @property string|null $pending_command_id
 * @property Carbon|null $started_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $maximum_ends_at
 * @property Carbon|null $finished_at
 * @property string|null $result_code
 * @property-read GameHouse $house
 */
final class HouseAuction extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected $attributes = ['state' => 'awaiting_bid'];

    /** @return BelongsTo<GameHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(GameHouse::class, 'house_id');
    }

    /** @return HasMany<HouseAuctionHold, $this> */
    public function holds(): HasMany
    {
        return $this->hasMany(HouseAuctionHold::class, 'auction_id');
    }

    /** @return HasMany<HouseAuctionAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(HouseAuctionAction::class, 'auction_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['terms' => 'array', 'leading_hold_id' => 'integer', 'started_at' => 'datetime',
            'ends_at' => 'datetime', 'maximum_ends_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
