<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUsageSource;
use App\Application\ItemShop\ShopImages;
use App\Models\Content\MediaAsset;
use App\Models\ItemShop\ShopProduct;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ShopProductMediaUsageSource implements MediaAssetUsageSource
{
    public function __construct(private ShopImages $images) {}

    /** Report each product that references the asset, including paused and hidden offers. */
    public function usages(MediaAsset $asset): iterable
    {
        $products = ShopProduct::query()
            ->select(['id', 'name', 'definition'])
            ->where('definition', 'like', '%'.$asset->uuid.'%')
            ->lazyById(100);

        foreach ($products as $product) {
            if (in_array($asset->uuid, $this->images->getMediaAssetReferences($product->definition), true)) {
                yield new MediaAssetUsageData('shop_product', $product->id, sprintf('Shop product %s', $product->name));
            }
        }
    }
}
