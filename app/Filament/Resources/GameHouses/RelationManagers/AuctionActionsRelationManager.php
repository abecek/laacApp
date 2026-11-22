<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\RelationManagers;

use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use App\Filament\Resources\HouseAuctions\RelationManagers\ActionsRelationManager;
use App\Models\GameHouse\HouseAuctionAction;
use Filament\Tables\Columns\TextColumn;

/** @SuppressWarnings("PHPMD.StaticAccess") Filament resource URL factory. */
final class AuctionActionsRelationManager extends ActionsRelationManager
{
    protected static string $relationship = 'auctionActions';

    /** Link each action to the auction that produced it. */
    protected function getAuctionColumns(): array
    {
        return [TextColumn::make('auction_id')->label('Auction')->url(
            fn (HouseAuctionAction $record): string => HouseAuctionResource::getUrl(
                'view',
                ['record' => $record->auction_id],
            ),
        )];
    }
}
