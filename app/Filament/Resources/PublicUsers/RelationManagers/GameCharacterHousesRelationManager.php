<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\GameHouse\HouseQueries;
use App\Application\GameHouse\ReadAdminHouseOwners;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\GameHouse\GameHouse;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** @SuppressWarnings("PHPMD.StaticAccess") Reuse the existing resource permissions and house links. */
final class GameCharacterHousesRelationManager extends RelationManager
{
    protected static string $relationship = 'gameCharacters';

    protected static ?string $title = 'Game Character Houses';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof User && is_a($pageClass, ViewPublicUser::class, true)
            && PublicUserResource::canView($ownerRecord) && GameHouseResource::canViewAny();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /** Show the account's current houses with direct links into the Houses resource. */
    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();
        assert($owner instanceof User);

        return $table->relationship(null)
            ->query(fn () => app(ReadAdminHouseOwners::class)
                ->forPublicUser(GameHouseResource::getEloquentQuery(), $owner))
            ->columns([
                TextColumn::make('name')->label('House')->searchable()->sortable()
                    ->url(fn (GameHouse $record): string => GameHouseResource::getUrl('view', ['record' => $record])),
                TextColumn::make('owner_character_name')->label('Owner character'),
                TextColumn::make('town_name')->label('Town')
                    ->state(fn (GameHouse $record): string => app(HouseQueries::class)->getTown($record)),
                TextColumn::make('local_type')->label('Type')
                    ->state(fn (GameHouse $record): string => app(HouseQueries::class)->getType($record)),
                TextColumn::make('owning_guild_name')->label('Owning guild')->placeholder('—')
                    ->url(GameHouseResource::getOwningGuildUrl(...)),
            ])->defaultSort('name');
    }
}
