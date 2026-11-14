<?php

declare(strict_types=1);

namespace App\Filament\Resources\GuildWarAgreements\RelationManagers;

use App\Filament\Resources\GuildOperations\GuildOperationColumns;
use App\Filament\Resources\GuildWarAgreements\GuildWarGuildColumns;
use App\Filament\Tables\Columns\JsonDataColumn;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'Operation journal';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->with(['user', 'admin', 'agreement.guildOne', 'agreement.guildTwo']))
            ->columns([...GuildWarGuildColumns::participants(), TextColumn::make('action')->badge(),
                ...GuildOperationColumns::actors(),
                JsonDataColumn::make('data')->label('Data'),
                TextColumn::make('created_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
            ])->defaultSort('id', 'desc')->paginated([10, 25, 50]);
    }
}
