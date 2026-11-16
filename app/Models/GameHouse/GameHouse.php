<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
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
 */
final class GameHouse extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'beds' => 'integer', 'rent' => 'integer', 'native_bid' => 'integer',
            'native_bid_end' => 'integer', 'paid_until' => 'integer', 'warnings' => 'integer',
            'observed_at' => 'datetime', 'source_missing_at' => 'datetime'];
    }
}
