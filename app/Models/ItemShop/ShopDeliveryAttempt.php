<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use App\Models\GameBridge\GameBridgeOperation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ShopDeliveryAttempt extends Model
{
    protected $connection = 'app';

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<GameBridgeOperation, $this> */
    public function command(): BelongsTo
    {
        return $this->belongsTo(GameBridgeOperation::class, 'bridge_operation_id');
    }
}
