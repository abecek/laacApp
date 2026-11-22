<?php

declare(strict_types=1);

namespace App\Filament\Resources\HouseAuctions\RelationManagers;

use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ActionsRelationManager extends RelationManager
{
    protected static string $relationship = 'actions';

    protected static ?string $title = 'Operation journal';

    /** @SuppressWarnings("PHPMD.StaticAccess") Shared Filament column factory. */
    public function table(Table $table): Table
    {
        return $table->columns([
            ...$this->getAuctionColumns(),
            TextColumn::make('kind')->label('Action'), TextColumn::make('amount')->numeric(),
            TextColumn::make('state')->badge(), TextColumn::make('result_code')->label('Result')->placeholder('—'),
            CopyableIdentifierColumn::bridgeCommand(),
            TextColumn::make('reason')->limit(50)->tooltip(fn ($state): ?string => is_string($state) ? $state : null),
            TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->defaultSort('house_auction_actions.id', 'desc')->paginated([25, 50, 100]);
    }

    /** @return list<TextColumn> */
    protected function getAuctionColumns(): array
    {
        return [];
    }
}
