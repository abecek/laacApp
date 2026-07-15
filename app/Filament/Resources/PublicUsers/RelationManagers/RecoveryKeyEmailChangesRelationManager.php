<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\Auth\UserRecoveryKeyEmailChange;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class RecoveryKeyEmailChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'recoveryKeyEmailChanges';

    protected static ?string $title = 'Recovery Key Email Changes';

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
            ->defaultSort('changed_at', 'desc')
            ->columns([
                TextColumn::make('old_email')
                    ->label('Previous Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('new_email')
                    ->label('New Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('changed_at')
                    ->label('Changed At')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('reported_at')
                    ->label('Reported At')
                    ->dateTime()
                    ->placeholder('Not reported')
                    ->sortable(),
                TextColumn::make('support_ticket_id')
                    ->label('Security Ticket')
                    ->formatStateUsing(fn (?int $state): ?string => $state === null ? null : '#'.$state)
                    ->placeholder('None')
                    ->url(fn (UserRecoveryKeyEmailChange $record): ?string => $record->support_ticket_id === null
                        ? null
                        : SupportTicketResource::getUrl('view', ['record' => $record->support_ticket_id]))
                    ->sortable(),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10, 25, 50]);
    }
}
