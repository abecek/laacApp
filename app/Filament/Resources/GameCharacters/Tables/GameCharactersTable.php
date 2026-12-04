<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Tables;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Deletion\CancelCharacterDeletion;
use App\Application\GameCharacter\Profiles\ChangeCharacterPublicVisibility;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\AdminUser;
use App\Models\GameDriver\GameCharacter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GameCharactersTable
{
    /** Add owner navigation and cross-account filters only to the standalone global listing. */
    public static function configureGlobal(Table $table): Table
    {
        return self::configure($table, [
            TextColumn::make('public_user_nickname')->label('Public User')->placeholder('No linked user')
                ->url(fn (GameCharacter $record): ?string => $record->public_user_id !== null
                    && PublicUserResource::canAccess()
                    ? PublicUserResource::getUrl('view', ['record' => $record->public_user_id]) : null),
        ], [...CharacterKickActions::make(),
            CharacterTeleportAction::make(), CharacterNameStrikeAction::make(),
        ])->pushFilters(GameCharacterFilters::make());
    }

    /**
     * Share character columns and authorized actions, allowing caller-specific columns immediately after level.
     *
     * @param  list<Column>  $afterLevelColumns
     * @param  list<Action>  $extraActions
     */
    public static function configure(Table $table, array $afterLevelColumns = [], array $extraActions = []): Table
    {
        return $table->modifyQueryUsing(
            fn (Builder $query): Builder => $query->with(['deletionRequest', 'profileImages'])
        )
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                ImageColumn::make('avatar_preview')->label('Avatar')->height(48)->width(48)
                    ->state(fn (GameCharacter $record): ?string => self::imageUrl($record, 'avatar'))
                    ->url(fn (GameCharacter $record): ?string => self::imageUrl($record, 'avatar'))->openUrlInNewTab(),
                ImageColumn::make('background_preview')->label('Background')->height(40)->width(87)
                    ->state(fn (GameCharacter $record): ?string => self::imageUrl($record, 'background'))
                    ->url(fn (GameCharacter $record): ?string => self::imageUrl($record, 'background'))
                    ->openUrlInNewTab(),
                TextColumn::make('vocation_name'), TextColumn::make('level')->sortable(),
                ...$afterLevelColumns,
                TextColumn::make('privileged')->label('Protected character')->badge(),
                TextColumn::make('deletionRequest.state')->label('Deletion state')->badge(),
                TextColumn::make('deletionRequest.due_at')->label('Deletion due (UTC)')
                    ->dateTime('Y-m-d H:i')->timezone('UTC'),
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
                ActionGroup::make([
                    ...$extraActions,
                    ...CharacterImageActions::make(),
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
                ])->label('Actions')->icon('heroicon-m-chevron-down')->button()->color('gray'),
            ])->contentFooter(view('filament.tables.character-kick-feedback'))
            ->description('Deletion cancellation is source-verified; purge cannot be cancelled once it begins.')
            ->recordUrl(null)->defaultSort('name')->paginated([10, 25, 50]);
    }

    /** Build an authenticated admin preview link; private storage paths never appear in grid HTML. */
    private static function imageUrl(GameCharacter $record, string $kind): ?string
    {
        $image = $record->profileImages->firstWhere('kind', $kind);

        return $image === null ? null : route('admin.character-images.show', ['image' => $image->id]);
    }
}
