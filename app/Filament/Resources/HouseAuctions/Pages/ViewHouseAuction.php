<?php

declare(strict_types=1);

namespace App\Filament\Resources\HouseAuctions\Pages;

use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewHouseAuction extends ViewRecord
{
    protected static string $resource = HouseAuctionResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") Filament action factory. */
    protected function getHeaderActions(): array
    {
        return [HouseAuctionResource::getApproveAction(), HouseAuctionResource::getCancelAction()];
    }
}
