<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopPointEntries\Pages;

use App\Filament\Resources\ShopPointEntries\ShopPointEntryResource;
use App\Filament\Support\ShopBalanceAdjustment;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ListShopPointEntries extends ListRecords
{
    protected static string $resource = ShopPointEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [ShopBalanceAdjustment::make()];
    }
}
