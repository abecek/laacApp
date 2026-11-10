<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameAccountReconstructions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ResendGameAccountReconstructionLink;
use App\Application\GameAccount\RevokeGameAccountReconstruction;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameAccount\GameAccountReconstructionConflict;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Filament\Resources\GameAccountReconstructions\Pages\ListGameAccountReconstructions;
use App\Filament\Resources\GameAccountReconstructions\Pages\ViewGameAccountReconstruction;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Models\AdminUser;
use App\Models\GameAccount\GameAccountReconstruction;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

/**
 * Operator view over pre-existing engine accounts awaiting recovery.
 *
 * The resource is read-only apart from two deliberate record actions. Records are not LAAC identities, so
 * they are never created or edited here; the import command owns their content.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class GameAccountReconstructionResource extends Resource
{
    protected static ?string $model = GameAccountReconstruction::class;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Account Reconstructions';

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('account_name')
                    ->label('Engine account')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Contact address')
                    ->searchable()
                    ->placeholder('none'),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                ReasonColumn::make('conflict_reason')
                    ->label('Conflict')
                    ->badge()
                    ->placeholder('-'),
                IconColumn::make('privileged')
                    ->label('Privileged')
                    ->boolean(),
                TextColumn::make('link_sent_at')
                    ->label('Link sent')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('never'),
                TextColumn::make('link_send_count')
                    ->label('Attempts')
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('imported_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::statusOptions()),
                SelectFilter::make('conflict_reason')->label('Conflict')->options(self::conflictOptions()),
                TernaryFilter::make('privileged'),
            ])
            ->recordActions([
                ViewAction::make(),
                self::resendAction(),
                self::revokeAction(),
            ])
            // Bulk delivery and bulk revocation are the largest operator-error surface in this flow.
            ->toolbarActions([])
            ->defaultSort('id');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Engine account')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('account_name')
                            ->label('Account name'),
                        TextEntry::make('email')
                            ->label('Contact address')
                            ->placeholder('None'),
                        TextEntry::make('external_account_id')
                            ->label('Engine account ID'),
                        TextEntry::make('privileged')
                            ->state(function (GameAccountReconstruction $record): string {
                                return $record->privileged ? 'Yes' : 'No';
                            })
                            ->badge(),
                        TextEntry::make('server_key')
                            ->label('Server'),
                        TextEntry::make('driver_key')
                            ->label('Driver'),
                        TextEntry::make('driver_profile')
                            ->label('Driver profile'),
                    ]),
                Section::make('Reconstruction lifecycle')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('status')
                            ->badge(),
                        TextEntry::make('conflict_reason')
                            ->label('Conflict')
                            ->badge()
                            ->placeholder('None'),
                        TextEntry::make('link_send_count')
                            ->label('Delivery attempts'),
                        TextEntry::make('link_sent_at')
                            ->label('Link sent at')
                            ->dateTime()
                            ->placeholder('Never'),
                        TextEntry::make('imported_at')
                            ->label('Imported at')
                            ->dateTime(),
                        TextEntry::make('last_imported_at')
                            ->label('Last observed at')
                            ->dateTime(),
                    ]),
                Section::make('Outcome')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('user.nickname')
                            ->label('Public User')
                            ->placeholder('Not created'),
                        TextEntry::make('game_account_link_id')
                            ->label('Game account link ID')
                            ->placeholder('Not created'),
                        TextEntry::make('completed_at')
                            ->label('Completed at')
                            ->dateTime()
                            ->placeholder('Not completed'),
                        TextEntry::make('revokedByAdminUser.nickname')
                            ->label('Revoked by')
                            ->placeholder('Not revoked'),
                        TextEntry::make('revoked_at')
                            ->label('Revoked at')
                            ->dateTime()
                            ->placeholder('Not revoked'),
                        TextEntry::make('updated_at')
                            ->label('Last updated at')
                            ->dateTime(),
                    ]),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::GameAccountsReconstructionView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return self::canAccess();
    }

    public static function canManage(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::GameAccountsReconstructionManage);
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
        return [
            'index' => ListGameAccountReconstructions::route('/'),
            'view' => ViewGameAccountReconstruction::route('/{record}'),
        ];
    }

    public static function resendAction(): Action
    {
        return Action::make('resendLink')
            ->label('Resend link')
            ->requiresConfirmation()
            ->modalDescription('Any link already sent for this account stops working.')
            ->visible(fn (): bool => self::canManage())
            ->action(function (GameAccountReconstruction $record): void {
                self::runManagedAction(
                    static function (AdminUser $actor) use ($record): void {
                        app(ResendGameAccountReconstructionLink::class)->resend($actor, $record);
                    },
                    'A new recovery link has been sent.',
                );
            });
    }

    public static function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label('Revoke')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('This is permanent. The account will not be offered for recovery again.')
            ->visible(fn (): bool => self::canManage())
            ->action(function (GameAccountReconstruction $record): void {
                self::runManagedAction(
                    static function (AdminUser $actor) use ($record): void {
                        app(RevokeGameAccountReconstruction::class)->revoke($actor, $record);
                    },
                    'The reconstruction has been revoked.',
                );
            });
    }

    /**
     * Run one operator action, reporting only bounded failure detail.
     *
     * A raw driver or mail exception carries hosts and credentials, so it never reaches the panel.
     *
     * @param  callable(AdminUser): void  $operation
     */
    private static function runManagedAction(callable $operation, string $successMessage): void
    {
        $actor = self::permissionChecker()->currentAdminUser();

        if (! $actor instanceof AdminUser || ! self::canManage()) {
            Notification::make()->danger()->title('Not authorized.')->send();

            return;
        }

        try {
            $operation($actor);
            Notification::make()->success()->title($successMessage)->send();
        } catch (GameAccountOperationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->danger()->title('The operation failed unexpectedly.')->send();
        }
    }

    /** @return array<string, string> */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (GameAccountReconstructionStatus::cases() as $status) {
            $options[$status->value] = ucfirst(str_replace('_', ' ', $status->value));
        }

        return $options;
    }

    /** @return array<string, string> */
    private static function conflictOptions(): array
    {
        $options = [];

        foreach (GameAccountReconstructionConflict::cases() as $conflict) {
            $options[$conflict->value] = ucfirst(str_replace('_', ' ', $conflict->value));
        }

        return $options;
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }
}
