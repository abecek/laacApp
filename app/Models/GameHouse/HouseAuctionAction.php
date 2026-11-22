<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $auction_id
 * @property int|null $hold_id
 * @property string|null $bridge_operation_id
 * @property string $kind
 * @property int $amount
 * @property string $state
 * @property string|null $result_code
 * @property string|null $expected_ownership_revision
 * @property-read HouseAuctionHold|null $hold
 */
final class HouseAuctionAction extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** @return BelongsTo<HouseAuctionHold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(HouseAuctionHold::class, 'hold_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
