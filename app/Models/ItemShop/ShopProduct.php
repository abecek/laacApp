<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use App\Domain\ItemShop\ShopProductType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string|null $description
 * @property string $state
 * @property ShopProductType $type
 * @property int $price
 * @property int $sort_order
 * @property int|null $promotion_price
 * @property Carbon|null $promotion_starts_at
 * @property Carbon|null $promotion_ends_at
 * @property string|null $promotion_description
 * @property array<string, mixed> $definition
 */
final class ShopProduct extends Model
{
    public const int MAX_SORT_ORDER = 2_147_483_647;

    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => ShopProductType::class,
            'price' => 'integer',
            'sort_order' => 'integer',
            'promotion_price' => 'integer',
            'promotion_starts_at' => 'datetime',
            'promotion_ends_at' => 'datetime',
            'definition' => 'array',
        ];
    }
}
