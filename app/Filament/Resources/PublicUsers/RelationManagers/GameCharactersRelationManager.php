<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\RelationManagers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\CancelCharacterDeletion;
use App\Application\GameCharacter\ChangeCharacterPublicVisibility;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\GameDriver\GameCharacter;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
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
            TextColumn::make('deletionRequest.state')->label('Deletion state')->badge(),
            TextColumn::make('deletionRequest.due_at')->label('Deletion due (UTC)')->dateTime('Y-m-d H:i'),
            TextColumn::make('deletionRequest.last_error')->label('Deletion attention')->limit(50)
                ->tooltip(fn (GameCharacter $record) => $record->deletionRequest?->last_error),
            ToggleColumn::make('public_visible')->label('Public visibility')
                ->disabled(fn (GameCharacter $record): bool => $record->deletion_pending
                    || ! app(AdminPermissionChecker::class)
                        ->currentCan(AdminPermissionKey::GameCharactersVisibilityManage))
                ->updateStateUsing(function (GameCharacter $record, bool $state): bool {
                    $actor = Filament::auth()->user();
                    assert($actor instanceof AdminUser);

                    return app(ChangeCharacterPublicVisibility::class)->change($actor, $record, $state);
                }),
        ])->filters([TernaryFilter::make('deletion_pending')->label('Pending deletion')])
            ->recordActions([
                Action::make('cancelDeletion')->label('Cancel deletion')->color('warning')->requiresConfirmation()
                    ->visible(fn (GameCharacter $record): bool => $record->deletion_pending
                        && in_array($record->deletionRequest?->state, ['marking', 'pending'], true)
                        && app(AdminPermissionChecker::class)
                            ->currentCan(AdminPermissionKey::GameCharactersDeletionCancel))
                    ->action(function (GameCharacter $record): void {
                        $actor = Filament::auth()->user();
                        assert($actor instanceof AdminUser);
                        $cancelled = app(CancelCharacterDeletion::class)->cancel($actor, $record);
                        Notification::make()->title($cancelled ? 'Deletion cancelled'
                            : 'Cancellation awaits source verification')
                            ->color($cancelled ? 'success' : 'warning')->send();
                    }),
            ])->description('Deletion cancellation is source-verified; purge cannot be cancelled once it begins.')
            ->recordUrl(null)->paginated([10, 25, 50]);
    }
}
