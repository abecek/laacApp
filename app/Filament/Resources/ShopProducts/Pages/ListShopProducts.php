<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopProducts\Pages;

use App\Filament\Resources\ShopProducts\ShopCatalogActions;
use App\Filament\Resources\ShopProducts\ShopProductResource;
use App\Models\ItemShop\ShopProduct;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ListShopProducts extends ListRecords
{
    protected static string $resource = ShopProductResource::class;

    /** Return the active form path so validation errors appear inside the product dialog. */
    public function getShopActionStatePath(): string
    {
        return $this->getMountedActionSchema()?->getStatePath() ?? '';
    }

    protected function getHeaderActions(): array
    {
        return [
            ShopCatalogActions::import(),
            ShopCatalogActions::export(),
            CreateAction::make()->createAnother(false)
                ->using(fn (array $data): ShopProduct => ShopProductResource::save(
                    null,
                    $data,
                    $this->getShopActionStatePath(),
                )),
        ];
    }
}
