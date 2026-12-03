<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopOrders\Pages;

use App\Filament\Resources\ShopOrders\ShopOrderResource;
use Filament\Resources\Pages\ListRecords;

final class ListShopOrders extends ListRecords
{
    protected static string $resource = ShopOrderResource::class;
}
