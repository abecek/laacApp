<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Filament\Resources\GameCharacters\Tables\CharacterKickActions;
use App\Filament\Resources\GameCharacters\Tables\CharacterNameStrikeAction;
use App\Filament\Resources\GameCharacters\Tables\CharacterTeleportAction;
use App\Filament\Resources\GameCharacters\Tables\GameCharactersTable;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class GameCharactersRelationManager extends RelationManager
{
    protected static string $relationship = 'gameCharacters';

    protected static ?string $title = 'Game Characters';

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();
        assert($owner instanceof User);

        return GameCharactersTable::configure($table, [], [
            ...CharacterKickActions::make($owner),
            CharacterTeleportAction::make($owner),
            CharacterNameStrikeAction::make($owner),
        ]);
    }
}
