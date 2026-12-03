<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use Illuminate\Database\Eloquent\Model;

final class ShopOrderMail extends Model
{
    protected $table = 'shop_order_mail';

    protected $connection = 'app';

    protected $primaryKey = 'shop_order_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
