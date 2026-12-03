<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property int $balance
 * @property int $reserved
 */
final class ShopWallet extends Model
{
    protected $connection = 'app';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['balance' => 'integer', 'reserved' => 'integer'];
    }
}
