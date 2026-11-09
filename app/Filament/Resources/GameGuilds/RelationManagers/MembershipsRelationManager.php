<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds\RelationManagers;

use App\Application\GameGuild\ListAdminGuildMembers;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class MembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'Members (source)';

    /** Read-only source membership; no SQL-only role or membership mutations are exposed. */
    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => app(ListAdminGuildMembers::class)
            ->decorate($query))->columns([
                TextColumn::make('character_name')->label('Name')->placeholder('Character not synchronized'),
                TextColumn::make('character_id')->label('TFS character ID')->searchable(),
                TextColumn::make('rank_name')->label('Rank'),
                TextColumn::make('data.nick')->label('Title')->limit(50)->tooltip(fn ($state) => $state),
                TextColumn::make('observed_at')->label('Observed (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
            ])->defaultSort('character_id')->paginated([10, 25, 50]);
    }
}
