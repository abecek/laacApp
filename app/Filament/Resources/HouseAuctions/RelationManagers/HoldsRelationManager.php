<?php

declare(strict_types=1);

namespace App\Filament\Resources\HouseAuctions\RelationManagers;

use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use App\Models\GameHouse\HouseAuctionHold;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class HoldsRelationManager extends RelationManager
{
    protected static string $relationship = 'holds';

    protected static ?string $title = 'Bidders and held funds';

    /** @SuppressWarnings("PHPMD.StaticAccess") Filament resource URL factory. */
    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('user.nickname')->label('Public User')
                ->url(fn (HouseAuctionHold $record): string => PublicUserResource::getUrl(
                    'view', ['record' => $record->user_id],
                )),
            TextColumn::make('character.name')->label('Character'),
            TextColumn::make('amount')->numeric()->label('Reserved gold'),
            TextColumn::make('state')->badge(),
            CopyableIdentifierColumn::make('reservation_id')->label('Reservation'),
            TextColumn::make('updated_at')->label('Updated (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->defaultSort('id', 'desc')->paginated([25, 50, 100]);
    }
}
