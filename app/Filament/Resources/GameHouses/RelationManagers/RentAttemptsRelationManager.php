<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\RelationManagers;

use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use App\Models\GameHouse\HouseRentAttempt;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class RentAttemptsRelationManager extends RelationManager
{
    protected static string $relationship = 'rentAttempts';

    protected static ?string $title = 'Rent history';

    /** @SuppressWarnings("PHPMD.StaticAccess") Shared Filament bridge link factory. */
    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with('publicUser:id'))->columns([
            CopyableIdentifierColumn::bridgeCommand(),
            TextColumn::make('bill_id')->label('Bill'),
            TextColumn::make('created_at')->label('Attempt (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
            TextColumn::make('bill.amount')->label('Amount')->numeric(),
            TextColumn::make('payer_name')->label('Payer')
                ->url(fn (HouseRentAttempt $record): ?string => $record->publicUser !== null
                    && PublicUserResource::canAccess()
                    ? PublicUserResource::getUrl('view', ['record' => $record->publicUser])
                    : null),
            TextColumn::make('state')->badge(),
            TextColumn::make('result_code')->label('Result')->placeholder('—'),
        ])->defaultSort('house_rent_attempts.id', 'desc');
    }
}
