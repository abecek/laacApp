<?php

declare(strict_types=1);

namespace App\Application\ItemShop\ViewModels;

final class ShopCurrencyLabel
{
    public function getName(): string
    {
        return trim((string) config('item-shop.currency_name')) ?: __('Shop points');
    }
}
