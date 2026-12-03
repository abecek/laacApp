<?php

declare(strict_types=1);

namespace App\Filament\Support;

trait ShopNavigation
{
    public static function getNavigationGroup(): string
    {
        return 'Item Shop';
    }

    /** Show the shop group in the sidebar when the storefront is enabled. */
    public static function shouldRegisterNavigation(): bool
    {
        return (bool) config('item-shop.enabled') && parent::shouldRegisterNavigation();
    }
}
