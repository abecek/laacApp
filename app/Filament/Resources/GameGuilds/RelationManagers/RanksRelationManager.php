<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class RanksRelationManager extends RelationManager
{
    protected static string $relationship = 'ranks';

    protected static ?string $title = 'Ranks (source)';

    /** Display customizable source labels without treating those labels as authorization roles. */
    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('external_id')->label('TFS rank ID'),
            TextColumn::make('data.name')->label('Name'),
            TextColumn::make('data.level')->label('Authority level'),
        ])->defaultSort('id')->paginated([10, 25, 50]);
    }
}
