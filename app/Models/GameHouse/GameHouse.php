<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_id
 * @property string $name
 * @property string $town_id
 * @property string|null $town_name
 * @property int $size
 * @property int $beds
 * @property int $rent
 * @property int|null $rent_override
 * @property int|null $next_rent_at
 * @property string|null $rent_ownership_key
 * @property string $owner_kind
 * @property string|null $owner_id
 * @property string|null $representative_id
 * @property string|null $source_type
 * @property string $local_type
 * @property int $native_bid
 * @property int $native_bid_end
 * @property int $paid_until
 * @property int $warnings
 * @property int $last_sync_run_id
 * @property Carbon $observed_at
 * @property Carbon|null $source_missing_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $first_purchase_price
 * @property int|null $acquisition_price
 * @property string|null $guild_external_id
 * @property string|null $ownership_revision
 * @property string|null $acquisition_operation_id
 * @property bool $market_held
 * @property-read string|null $owner_character_name Character name selected by an ownership query.
 * @property-read int|null $owner_character_id Local character ID selected for the private account listing.
 * @property-read string|null $owner_character_normalized Normalized name selected for the private account listing.
 * @property-read int|null $public_profile_character_id Local ID of the uniquely matched public character profile.
 * @property-read int|null $owner_public_user_id Linked LAAC user selected by the admin query.
 * @property-read string|null $owner_character_url Public profile URL for the matched owner, when available.
 * @property-read string|null $owning_guild_name Guild name selected by the admin query.
 * @property-read int|null $owning_guild_id Local guild ID selected by the admin query.
 * @property-read HouseRentBill|null $activeRentBill
 * @property-read HouseAuction|null $activeAuction
 * @property-read Collection<int, HouseAuction> $auctions
 * @property-read Collection<int, HouseAuctionAction> $auctionActions
 * @property-read Collection<int, HouseRentAttempt> $rentAttempts
 * @property-read Collection<int, HousePossessionCase> $possessionCases
 */
final class GameHouse extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** @return HasOne<HouseAuction, $this> */
    public function activeAuction(): HasOne
    {
        return $this->hasOne(HouseAuction::class, 'house_id')->whereNotNull('active_house_id');
    }

    /** @return HasMany<HouseAuction, $this> */
    public function auctions(): HasMany
    {
        return $this->hasMany(HouseAuction::class, 'house_id');
    }

    /** @return HasManyThrough<HouseAuctionAction, HouseAuction, $this> */
    public function auctionActions(): HasManyThrough
    {
        return $this->hasManyThrough(HouseAuctionAction::class, HouseAuction::class, 'house_id', 'auction_id');
    }

    /** @return HasOne<HouseRentBill, $this> */
    public function activeRentBill(): HasOne
    {
        return $this->hasOne(HouseRentBill::class, 'active_house_id');
    }

    /** @return HasManyThrough<HouseRentAttempt, HouseRentBill, $this> */
    public function rentAttempts(): HasManyThrough
    {
        return $this->hasManyThrough(HouseRentAttempt::class, HouseRentBill::class, 'house_id', 'bill_id');
    }

    /** @return HasMany<HousePossessionCase, $this> */
    public function possessionCases(): HasMany
    {
        return $this->hasMany(HousePossessionCase::class, 'house_id');
    }

    public function getEffectiveRent(): int
    {
        return $this->rent_override ?? $this->rent;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['first_purchase_price' => 'integer', 'acquisition_price' => 'integer',
            'rent_override' => 'integer', 'next_rent_at' => 'integer',
            'size' => 'integer', 'beds' => 'integer', 'rent' => 'integer', 'native_bid' => 'integer',
            'native_bid_end' => 'integer', 'paid_until' => 'integer', 'warnings' => 'integer',
            'observed_at' => 'datetime', 'source_missing_at' => 'datetime', 'market_held' => 'boolean'];
    }
}
