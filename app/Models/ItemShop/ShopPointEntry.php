<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use Illuminate\Database\Eloquent\Model;

/** @property int $user_id */
final class ShopPointEntry extends Model
{
    protected $connection = 'app';

    public $timestamps = false;

    protected $guarded = [];
}
