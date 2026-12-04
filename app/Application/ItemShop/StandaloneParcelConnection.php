<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Application\ItemShop\Contracts\StandaloneParcelProviderInterface;
use App\Application\ItemShop\Contracts\StandaloneParcelTransportInterface;
use App\Domain\ItemShop\ShopProductType;
use App\Models\ItemShop\ShopProduct;
use Throwable;

final class StandaloneParcelConnection
{
    /** @var array<string, string> */
    private array $scope = [];

    private ?StandaloneParcelTransportInterface $adapter = null;

    public function __construct(
        private readonly GameDriverConfiguration $driver,
        private readonly ResolveActiveGameDriver $drivers,
    ) {}

    /** Offer one item type when the delivery adapter accepts its configured quantity. */
    public function supports(ShopProduct $product): bool
    {
        $count = $product->definition['items'][0]['count'] ?? 0;

        return $product->type === ShopProductType::Item && count($product->definition['items'] ?? []) === 1
            && ($this->transport()?->supportsUnits((int) $count) ?? false);
    }

    public function supportsTown(int $townId): bool
    {
        return $this->transport()?->supportsTown($townId) ?? false;
    }

    public function available(): bool
    {
        try {
            return $this->transport()?->hasHeartbeat($this->driver->serverKey()) ?? false;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /** Reuse one driver adapter across the storefront's offers while its configured world is the same. */
    public function transport(): ?StandaloneParcelTransportInterface
    {
        $scope = $this->driver->scope();
        if ($this->adapter !== null && $scope === $this->scope) {
            return $this->adapter;
        }
        $this->adapter = null;
        $this->scope = $scope;
        try {
            $driver = $this->drivers->resolve();
            if ($driver instanceof StandaloneParcelProviderInterface) {
                $this->adapter = $driver->standaloneParcelTransport();
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return $this->adapter;
    }
}
