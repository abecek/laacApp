<?php

declare(strict_types=1);

namespace App\Models\ItemShop;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $points
 * @property int $amount
 * @property string $currency
 * @property array<string, array{name?: string|null, description?: string|null}>|null $translations
 * @property list<array{countries:list<string>, currency:string, amount:int}>|null $regional_prices
 * @property bool $is_active
 */
final class ShopPointPack extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'amount' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'translations' => 'array',
            'regional_prices' => 'array',
        ];
    }
}
