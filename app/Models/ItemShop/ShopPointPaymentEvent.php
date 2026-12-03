<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type
 * @property string $gateway
 * @property string $mode
 * @property string|null $shop_point_payment_id
 * @property string|null $provider_session_id
 * @property string|null $provider_payment_id
 * @property string|null $provider_charge_id
 * @property string|null $provider_event_id
 * @property string|null $provider_code
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 */
final class ShopPointPaymentEvent extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime'];
    }
}
