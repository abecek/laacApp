<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\RelationManagers;

use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Filament\Resources\HouseAuctions\HouseAuctionResource;
use App\Models\GameHouse\HouseAuction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class AuctionsRelationManager extends RelationManager
{
    protected static string $relationship = 'auctions';

    /** @SuppressWarnings("PHPMD.StaticAccess") Filament resource URL factory. */
    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('Auction')->url(fn (HouseAuction $record): string => HouseAuctionResource::getUrl('view', ['record' => $record])),
            TextColumn::make('state')->badge()->formatStateUsing(
                fn (string $state): string => HouseAuctionLabels::state($state),
            ),
            TextColumn::make('result_code')->label('Result')->placeholder('—'),
            TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->defaultSort('id', 'desc')->paginated([25, 50, 100]);
    }
}
