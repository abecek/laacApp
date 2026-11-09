<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\RelationManagers;

use App\Filament\Resources\GuildOperations\GuildOperationColumns;
use App\Filament\Tables\Columns\JsonDataColumn;
use App\Filament\Tables\Columns\ReasonColumn;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class OperationsRelationManager extends RelationManager
{
    protected static string $relationship = 'operations';

    protected static ?string $title = 'Operation journal';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'admin']))
            ->columns([TextColumn::make('action')->badge(), TextColumn::make('state')->badge(),
                ...GuildOperationColumns::actors(), ReasonColumn::make('reason'),
                JsonDataColumn::make('payload')->label('Data'),
                TextColumn::make('created_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            ])->defaultSort('created_at', 'desc')->paginated([10, 25, 50]);
    }
}
