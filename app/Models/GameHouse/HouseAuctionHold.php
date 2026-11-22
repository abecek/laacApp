<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $auction_id
 * @property int $user_id
 * @property int $character_id
 * @property string $external_account_id
 * @property string $external_character_id
 * @property string $reservation_id
 * @property string|null $guild_external_id
 * @property int $amount
 * @property string $state
 * @property-read HouseAuctionAction|null $latestBid
 * @property-read HouseAuctionAction|null $latestAcceptedBid
 * @property-read GameCharacter|null $character
 * @property-read User|null $user
 */
final class HouseAuctionHold extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected $attributes = ['state' => 'reserving', 'amount' => 0];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<GameCharacter, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(GameCharacter::class);
    }

    /**
     * Keep submitted amounts/refusals separate from confirmed escrow; later refunds are not bid attempts.
     *
     * @return HasOne<HouseAuctionAction, $this>
     */
    public function latestBid(): HasOne
    {
        return $this->hasOne(HouseAuctionAction::class, 'hold_id')->ofMany(['id' => 'max'],
            fn (Builder $query) => $query->where('kind', 'reserve'));
    }

    /**
     * Find the last confirmed increase even when a newer attempt is pending or rejected.
     *
     * @return HasOne<HouseAuctionAction, $this>
     */
    public function latestAcceptedBid(): HasOne
    {
        return $this->hasOne(HouseAuctionAction::class, 'hold_id')->ofMany(['id' => 'max'],
            fn (Builder $query) => $query->where('kind', 'reserve')->where('state', 'applied'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
