<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use App\Models\User;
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
 * @property string $market
 * @property int|null $seller_user_id
 * @property int|null $seller_character_id
 * @property string|null $seller_guid
 * @property string|null $seller_account_id
 * @property string|null $listing_account_id
 * @property string|null $seller_guild_id
 * @property int|null $seller_guild_birth
 * @property string|null $seller_ownership_revision
 * @property string|null $seller_acquisition_operation_id
 * @property array{mode: string, rate: int, area: int, amount: int}|null $listing_fee
 * @property int|null $buy_now_price
 * @property int $listing_revision
 * @property Carbon|null $published_at
 * @property-read GameHouse $house
 * @property-read User|null $sellerUser
 * @property-read HouseAuctionHold|null $leadingHold
 */
final class HouseAuction extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected $attributes = ['state' => 'awaiting_bid', 'market' => 'primary', 'listing_revision' => 1];

    /** Primary auctions are public before the first bid; resale terms become public on publication. */
    public function isVisibleOnMarket(): bool
    {
        return $this->market === 'primary' || ($this->published_at !== null && $this->state !== 'awaiting_approval');
    }

    /** @return BelongsTo<GameHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(GameHouse::class, 'house_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sellerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    /** @return BelongsTo<HouseAuctionHold, $this> */
    public function leadingHold(): BelongsTo
    {
        return $this->belongsTo(HouseAuctionHold::class, 'leading_hold_id');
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
            'ends_at' => 'datetime', 'maximum_ends_at' => 'datetime', 'finished_at' => 'datetime',
            'published_at' => 'datetime', 'listing_fee' => 'array', 'buy_now_price' => 'integer', 'listing_revision' => 'integer',
            'seller_user_id' => 'integer', 'seller_character_id' => 'integer', 'seller_guild_birth' => 'integer'];
    }
}
