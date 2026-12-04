<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Admin\ListAdminGameCharacters;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameCharacters\Pages\ListGameCharacters;
use App\Filament\Resources\GameCharacters\Tables\GameCharactersTable;
use App\Models\GameDriver\GameCharacter;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * List every local character, including unlinked and non-public rows, without reading the game database.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class GameCharacterResource extends Resource
{
    protected static ?string $model = GameCharacter::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Game Characters';

    protected static ?int $navigationSort = 21;

    public static function table(Table $table): Table
    {
        return GameCharactersTable::configureGlobal($table);
    }

    /** @return Builder<GameCharacter> */
    public static function getEloquentQuery(): Builder
    {
        return app(ListAdminGameCharacters::class)->query();
    }

    public static function canAccess(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ListGameCharacters::route('/')];
    }
}
