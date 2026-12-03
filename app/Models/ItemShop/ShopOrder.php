<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use App\Domain\ItemShop\ShopOrderState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $account_id
 * @property string|null $character_id
 * @property string|null $character_name
 * @property string $locale
 * @property int|null $town_id
 * @property string|null $town_name
 * @property int $points
 * @property int $attempts
 * @property string|null $bridge_operation_id
 * @property string|null $result_code
 * @property ShopOrderState $state
 * @property Carbon $created_at
 * @property Carbon|null $completed_at
 */
final class ShopOrder extends Model
{
    protected $connection = 'app';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /** @return HasMany<ShopOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ShopOrderLine::class);
    }

    /** @return HasMany<ShopDeliveryAttempt, $this> */
    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(ShopDeliveryAttempt::class)->orderBy('id');
    }

    /** @return HasOne<ShopOrderMail, $this> */
    public function mail(): HasOne
    {
        return $this->hasOne(ShopOrderMail::class);
    }

    protected function casts(): array
    {
        return [
            'state' => ShopOrderState::class,
            'points' => 'integer',
            'attempts' => 'integer',
            'town_id' => 'integer',
            'completed_at' => 'datetime',
        ];
    }
}
