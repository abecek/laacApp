<?php

declare(strict_types=1);

namespace App\Filament\Resources\HouseAuctions\RelationManagers;

use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use App\Models\GameHouse\HouseAuctionAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class ActionsRelationManager extends RelationManager
{
    protected static string $relationship = 'actions';

    protected static ?string $title = 'Operation journal';

    /** @SuppressWarnings("PHPMD.StaticAccess") Filament resource URL factory. */
    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('kind')->label('Action'), TextColumn::make('amount')->numeric(),
            TextColumn::make('state')->badge(), TextColumn::make('result_code')->label('Result')->placeholder('—'),
            CopyableIdentifierColumn::make('bridge_operation_id')->label('Bridge command')
                ->url(fn (HouseAuctionAction $record): ?string => $record->bridge_operation_id !== null
                    && GameBridgeOperationResource::canViewAny()
                    ? GameBridgeOperationResource::getUrl('index',
                        ['search' => $record->bridge_operation_id]) : null),
            TextColumn::make('reason')->limit(50)->tooltip(fn ($state): ?string => is_string($state) ? $state : null),
            TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->defaultSort('id', 'desc')->paginated([25, 50, 100]);
    }
}
