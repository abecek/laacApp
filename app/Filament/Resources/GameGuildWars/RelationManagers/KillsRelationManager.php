<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuildWars\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class KillsRelationManager extends RelationManager
{
    protected static string $relationship = 'kills';

    protected static ?string $title = 'Recorded war kills';

    /** Historical names are event text, not proof of a current player's identity. */
    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('data.killer')->label('Killer'), TextColumn::make('data.target')->label('Victim'),
            TextColumn::make('guild_id')->label('Killer guild ID'),
            TextColumn::make('target_guild_id')->label('Victim guild ID'),
            TextColumn::make('occurred_at')->label('Occurred (UTC)')
                ->formatStateUsing(fn ($state): string => gmdate('Y-m-d H:i', (int) $state)),
        ])->defaultSort('occurred_at', 'desc')->paginated([10, 25, 50]);
    }
}
