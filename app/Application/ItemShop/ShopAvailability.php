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
        private StandaloneParcelConnection $parcels,
    ) {}

    /** @return list<string> Only a currently compatible consumer may advertise saleable products. */
    public function getOperations(): array
    {
        return $this->getStorefrontOperations() ?? [];
    }

    /** @return list<string>|null A stale consumer closes checkout for the selected backend. */
    public function getStorefrontOperations(): ?array
    {
        return match (config('item-shop.delivery_backend')) {
            'bridge' => $this->getBridgeOperations(),
            StandaloneParcelDelivery::BACKEND => $this->parcels->available() ? [StandaloneParcelDelivery::OPERATION] : null,
            default => null,
        };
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
    public function supportsTown(int $townId, array $operations): bool
    {
        return ! in_array(StandaloneParcelDelivery::OPERATION, $operations, true)
            || $this->parcels->supportsTown($townId);
    }

    /** @param list<string> $operations */
    public function isSaleable(ShopProduct $product, array $operations): bool
    {
        $supported = in_array($product->type->getOperation(), $operations, true)
            || (in_array(StandaloneParcelDelivery::OPERATION, $operations, true)
                && $this->parcels->supports($product));

        return $product->state === 'active' && $supported
            && (! $product->type->isParcel() || $this->destination->isConfigured())
            && (! $product->type->isOutfit()
                || isset($product->definition['female_look_type'], $product->definition['male_look_type']));
    }
}
