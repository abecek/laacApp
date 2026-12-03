<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use App\Domain\ItemShop\PointPaymentState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int|null $user_id
 * @property int $buyer_id
 * @property int|null $shop_point_pack_id
 * @property string $checkout_key
 * @property string $pack_name
 * @property string|null $pack_description
 * @property bool $fixed_currency
 * @property string $gateway
 * @property string $mode
 * @property bool $uses_wallet
 * @property int $points
 * @property int $amount
 * @property string $currency
 * @property PointPaymentState $state
 * @property string|null $provider_session_id
 * @property string|null $provider_payment_id
 * @property string|null $provider_charge_id
 * @property string $return_url
 * @property Carbon $checkout_expires_at
 * @property Carbon|null $next_check_at
 * @property Carbon|null $credited_at
 * @property Carbon|null $reversed_at
 * @property bool $purchase_hold
 * @property int $refunded_amount
 * @property int $reviewed_refund_amount
 * @property int $reversed_points
 * @property int $check_failures
 * @property string|null $result_code
 */
final class ShopPointPayment extends Model
{
    public const string STRIPE_GATEWAY = 'stripe';

    protected $connection = 'app';

    protected $guarded = [];

    protected $attributes = ['gateway' => self::STRIPE_GATEWAY];

    protected $keyType = 'string';

    public $incrementing = false;

    /** @return HasMany<ShopPointPaymentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ShopPointPaymentEvent::class)->latest('id');
    }

    /**
     * Limit provider-specific operations to their own payments.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForGateway(Builder $query, string $gateway): void
    {
        $query->where('gateway', $gateway);
    }

    protected function casts(): array
    {
        return [
            'uses_wallet' => 'boolean',
            'fixed_currency' => 'boolean',
            'state' => PointPaymentState::class,
            'checkout_expires_at' => 'datetime',
            'next_check_at' => 'datetime',
            'credited_at' => 'datetime',
            'reversed_at' => 'datetime',
            'purchase_hold' => 'boolean',
        ];
    }
}
