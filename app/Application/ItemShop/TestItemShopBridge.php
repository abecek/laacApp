<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameBridge\TestGameBridge;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\ItemShop\ShopProductType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Throwable;

/** Report the round-trip acknowledgement alongside the capabilities offered to Item Shop checkout. */
final readonly class TestItemShopBridge
{
    public function __construct(
        private TestGameBridge $bridge,
        private ShopAvailability $availability,
        private ShopDestination $destination,
    ) {}

    /**
     * Start the existing bridge round trip while the shop is enabled.
     *
     * @throws AuthorizationException When the shop is disabled or diagnostic access is denied.
     * @throws GameBridgeException|GameDriverOperationException When the bridge or diagnostic handler is unavailable.
     * @throws ModelNotFoundException|QueryException When the bridge journal cannot be read or written.
     * @throws Throwable If a journal model-event listener fails.
     */
    public function start(): string
    {
        $this->ensureShopIsEnabled();

        if (config('item-shop.delivery_backend') === StandaloneParcelDelivery::BACKEND) {
            $this->bridge->authorize();

            return StandaloneParcelDelivery::BACKEND;
        }

        return $this->bridge->start();
    }

    /**
     * @return array{state: string, description: string}
     *
     * @throws AuthorizationException When the shop is disabled or diagnostic access is denied.
     * @throws ModelNotFoundException|QueryException When the diagnostic is missing or the journal is unavailable.
     * @throws Throwable If a journal model-event listener fails.
     */
    public function result(string $id): array
    {
        $this->ensureShopIsEnabled();
        if ($id === StandaloneParcelDelivery::BACKEND) {
            $this->bridge->authorize();
            $ready = in_array(StandaloneParcelDelivery::OPERATION, $this->availability->getOperations(), true);

            return ['state' => $ready ? 'success' : 'warning', 'description' => $ready
                ? 'Standalone parcel GlobalEvent heartbeat is fresh.'
                : 'No fresh standalone parcel heartbeat. Check the profile, server key, SQL and mailbox tile.'];
        }
        $result = $this->bridge->result($id);
        if ($result['state'] !== 'success') {
            return $result;
        }

        return $this->getDeliveryStatus();
    }

    /**
     * @return array{state: string, description: string}
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Enumerate the same product types used at checkout.
     */
    private function getDeliveryStatus(): array
    {
        $operations = $this->availability->getOperations();
        $types = [];
        foreach (ShopProductType::cases() as $type) {
            if (in_array($type->getOperation(), $operations, true)) {
                $types[] = $type->getLabel();
            }
        }
        if ($types === []) {
            return ['state' => 'warning', 'description' => 'TFS replied, but no Item Shop delivery operations are '
                .'advertised. Check patch 011, shop_delivery.lua and the allow_shop_delivery setting.'];
        }

        $description = 'TFS replied. Advertised Item Shop delivery types: '.implode(', ', $types).'.';
        if (in_array(ShopProductType::Item->getOperation(), $operations, true) && ! $this->destination->isConfigured()) {
            return ['state' => 'warning', 'description' => $description
                .' Set a default delivery town ID that is not excluded in System Settings to enable parcel purchases.'];
        }

        return ['state' => 'success', 'description' => $description];
    }

    /** @throws AuthorizationException If the storefront was disabled before this diagnostic request. */
    private function ensureShopIsEnabled(): void
    {
        if (! config('item-shop.enabled')) {
            throw new AuthorizationException;
        }
    }
}
