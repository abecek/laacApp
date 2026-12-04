<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Models\ItemShop\ShopProduct;
use Illuminate\Database\Eloquent\Builder;

final class ShopCatalog
{
    public function isVisible(bool $authenticated): bool
    {
        return (bool) config('item-shop.enabled') && ($authenticated || (bool) config('item-shop.guest_catalog'));
    }

    /** @return Builder<ShopProduct> */
    public function getVisibleProducts(): Builder
    {
        return ShopProduct::query()
            ->whereIn('state', ['active', 'paused'])
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function isPromotionActive(ShopProduct $product): bool
    {
        $time = now();

        return $product->promotion_price !== null && $product->promotion_starts_at !== null
            && $product->promotion_ends_at !== null && $time->gte($product->promotion_starts_at)
            && $time->lt($product->promotion_ends_at);
    }

    public function getPrice(ShopProduct $product): int
    {
        return $this->isPromotionActive($product) ? ($product->promotion_price ?? $product->price) : $product->price;
    }

    /** A changed price, product definition or promotion window requires a fresh confirmation. */
    public function getRevision(ShopProduct $product, int $price): string
    {
        return hash('sha256', serialize([
            $product->sku, $product->type->value, $product->name, $product->definition, $price,
            config('item-shop.delivery_backend'),
            $product->type->isParcel() ? [
                config('item-shop.default_town_id'), config('item-shop.use_character_town'),
            ] : null,
            $product->promotion_starts_at?->getTimestamp(), $product->promotion_ends_at?->getTimestamp(),
        ]));
    }
}
