<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Filament\Resources\GameCharacters\Tables\GameCharactersTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class GameCharactersRelationManager extends RelationManager
{
    protected static string $relationship = 'gameCharacters';

    protected static ?string $title = 'Game Characters';

    public function table(Table $table): Table
    {
        return GameCharactersTable::configure($table);
    }
}
