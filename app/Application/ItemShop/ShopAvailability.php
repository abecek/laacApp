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
        private ShopDestination $destination,
    ) {}

    /** @return list<string> Only a currently compatible consumer may advertise saleable products. */
    public function getOperations(): array
    {
        return $this->getBridgeOperations() ?? [];
    }

    /**
     * Distinguish an unavailable bridge from an enabled server with no delivery operations.
     *
     * @return list<string>|null Null when the enabled bridge cannot provide a fresh capability list.
     */
    public function getBridgeOperations(): ?array
    {
        if (! (bool) config('game-bridge.enabled')) {
            return [];
        }

        try {
            return $this->bridge->capabilities();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /** @param list<string> $operations */
    public function isSaleable(ShopProduct $product, array $operations): bool
    {
        return $product->state === 'active' && in_array($product->type->getOperation(), $operations, true)
            && (! $product->type->isParcel() || $this->destination->isConfigured())
            && (! $product->type->isOutfit()
                || isset($product->definition['female_look_type'], $product->definition['male_look_type']));
    }
}
