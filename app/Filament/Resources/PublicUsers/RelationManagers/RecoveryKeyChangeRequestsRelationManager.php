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
use Illuminate\Database\Eloquent\Model;

class RecoveryKeyChangeRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'recoveryKeyChangeRequests';

    protected static ?string $title = 'Recovery Key Change Requests';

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
            ->defaultSort('requested_at', 'desc')
            ->columns([
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('requested_at')
                    ->label('Requested At')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('activates_at')
                    ->label('Activates At')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('activated_at')
                    ->label('Activated At')
                    ->dateTime()
                    ->placeholder('Not activated')
                    ->sortable(),
                TextColumn::make('cancelled_at')
                    ->label('Cancelled At')
                    ->dateTime()
                    ->placeholder('Not cancelled')
                    ->sortable(),
                TextColumn::make('cancellation_support_ticket_id')
                    ->label('Security Ticket')
                    ->placeholder('None')
                    ->sortable(),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10, 25, 50]);
    }
}
