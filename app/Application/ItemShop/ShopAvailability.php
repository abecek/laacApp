<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameBridge\GameBridgeConnection;
use App\Models\ItemShop\ShopProduct;
use Throwable;

final readonly class ShopAvailability
{
    public function __construct(
        private GameBridgeConnection $bridge,
    ) {}

    /** @return list<string> Only a currently compatible consumer may advertise saleable products. */
    public function getOperations(): array
    {
        if (! (bool) config('game-bridge.enabled')) {
            return [];
        }

        try {
            return $this->bridge->capabilities();
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /** @param list<string> $operations */
    public function isSaleable(ShopProduct $product, array $operations): bool
    {
        return $product->state === 'active' && in_array($product->type->getOperation(), $operations, true)
            && (! $product->type->isParcel() || (int) config('item-shop.town_id') > 0);
    }
}
