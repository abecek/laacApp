<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\ChangeCharacterPublicVisibility;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameDriver\GameCharacter;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class GameCharactersRelationManager extends RelationManager
{
    protected static string $relationship = 'gameCharacters';

    protected static ?string $title = 'Game Characters';

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('vocation_name'), TextColumn::make('level'),
            TextColumn::make('privileged')->label('Protected character')->badge(),
            ToggleColumn::make('public_visible')->label('Public visibility')
                ->disabled(fn (): bool => ! app(AdminPermissionChecker::class)
                    ->currentCan(AdminPermissionKey::GameCharactersVisibilityManage))
                ->updateStateUsing(function (GameCharacter $record, bool $state): bool {
                    $actor = Filament::auth()->user();
                    assert($actor instanceof AdminUser);

                    return app(ChangeCharacterPublicVisibility::class)->change($actor, $record, $state);
                }),
        ])->description('Public visibility never overrides source hiding or protected character groups.')
            ->recordUrl(null)->paginated([10, 25, 50]);
    }
}
