<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LoginEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'loginEvents';

    protected static ?string $title = 'User Login Events';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof User
            && is_a($pageClass, ViewPublicUser::class, true)
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersView);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest('logged_in_at'))
            ->columns([
                TextColumn::make('logged_in_at')
                    ->label('Logged In At')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('ip_address')
                    ->label('IP Address')
                    ->searchable(),
                TextColumn::make('user_agent')
                    ->label('User Agent')
                    ->limit(80)
                    ->tooltip(fn ($state): ?string => filled($state) ? (string) $state : null),
                TextColumn::make('created_at')
                    ->label('Recorded At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10, 25, 50]);
    }
}
