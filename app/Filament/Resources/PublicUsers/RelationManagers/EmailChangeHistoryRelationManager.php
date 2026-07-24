<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\Auth\UserEmailChangeHistory;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class EmailChangeHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'emailChangeHistory';

    protected static ?string $title = 'Email Change History';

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
                TextColumn::make('method')
                    ->badge()
                    ->formatStateUsing(fn (EmailChangeMethod $state): string => $state->label())
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state)))
                    ->sortable(),
                TextColumn::make('old_email')
                    ->label('Previous Email')
                    ->searchable(),
                TextColumn::make('new_email')
                    ->label('New Email')
                    ->searchable(),
                TextColumn::make('requested_at')
                    ->label('Requested At')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('expires_at')
                    ->label('Expires At')
                    ->dateTime()
                    ->placeholder('Not applicable')
                    ->sortable(),
                TextColumn::make('changed_at')
                    ->label('Changed At')
                    ->dateTime()
                    ->placeholder('Not changed')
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
                    ->url(fn (UserEmailChangeHistory $record): ?string => $record->support_ticket_id === null
                        ? null
                        : SupportTicketResource::getUrl('view', ['record' => $record->support_ticket_id]))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('method')
                    ->options([
                        EmailChangeMethod::AccountAction->value => EmailChangeMethod::AccountAction->label(),
                        EmailChangeMethod::RecoveryKey->value => EmailChangeMethod::RecoveryKey->label(),
                    ]),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10, 25, 50]);
    }
}
