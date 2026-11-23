<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $house_id
 * @property string $ownership_key
 * @property string $reason
 * @property int $event_at
 * @property int $protected_until
 * @property int|null $next_premium_notice_at
 * @property string $state
 * @property string|null $result_code
 * @property string|null $bridge_operation_id
 */
final class HousePossessionCase extends Model
{
    public const string PREMIUM_DISABLED = 'premium_disabled';

    protected $connection = 'app';

    protected $guarded = [];
}
