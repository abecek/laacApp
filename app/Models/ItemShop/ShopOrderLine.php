<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use App\Domain\ItemShop\ShopProductType;
use Illuminate\Database\Eloquent\Model;

/**
 * @property ShopProductType $type
 * @property string $name
 * @property int $quantity
 * @property array<string, mixed> $definition
 */
final class ShopOrderLine extends Model
{
    protected $connection = 'app';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['type' => ShopProductType::class, 'quantity' => 'integer', 'definition' => 'array'];
    }
}
