<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ViewModels\ShopCurrencyLabel;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Consent\AgreementRequirement;
use App\Filament\Resources\PublicUsers\Pages\EditPublicUser;
use App\Filament\Resources\PublicUsers\Pages\ListPublicUsers;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\RelationManagers\CurrentGameBanRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\EmailChangeHistoryRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\GameBanHistoryRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharacterHousesRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharacterOperationsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\GameCharactersRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\LoginEventsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\PointPaymentsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\RecoveryKeyChangeRequestsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\ShopOrdersRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\SupportTicketsRelationManager;
use App\Filament\Resources\ShopPointEntries\ShopPointEntryResource;
use App\Filament\Support\ShopBalanceAdjustment;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\RelationManagers\RelationManagerConfiguration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class PublicUserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Public Users';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('status')
                    ->options(self::statusOptions())
                    ->disableOptionWhen(fn (string $value): bool => $value === PublicUserStatus::Banned->value)
                    ->disabled(fn (?User $record): bool => $record?->status === PublicUserStatus::Banned)
                    ->required(),
                Textarea::make('moderation_reason')
                    ->label('Moderation Reason')
                    ->maxLength(500)
                    ->rows(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nickname')
                    ->label('Public User')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('country_code')
                    ->label('Country')
                    ->sortable(),
                TextColumn::make('email_verified_at')
                    ->label('Email Verified')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('latestLoginEvent.logged_in_at')
                    ->label('Last Login At')
                    ->dateTime(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('hidden_characters')->label('Has non-public characters')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('gameCharacters',
                            fn (Builder $characters): Builder => $characters->where('public_visible', false)),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave('gameCharacters',
                            fn (Builder $characters): Builder => $characters->where('public_visible', false)),
                    ),
                SelectFilter::make('status')
                    ->options(self::statusOptions()),
                SelectFilter::make('country_code')
                    ->label('Country')
                    ->options(self::countryOptions()),
                TernaryFilter::make('email_verified_at')
                    ->label('Email Verified')
                    ->nullable(),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('created_from')
                            ->label('Created From'),
                        DatePicker::make('created_until')
                            ->label('Created Until'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::applyCreatedAtFilter($query, $data)),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (): bool => self::canEditStatus()),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('nickname'),
                TextEntry::make('email'),
                TextEntry::make('status')
                    ->badge(),
                TextEntry::make('access_restrictions')->label('Account access')->badge()
                    ->state(fn (User $record): ?string => match (app(CharacterAccessHolds::class)
                        ->getWebRestriction($record)) {
                        'security_report' => 'Suspended pending security review',
                        'name_strike' => 'Restricted pending character rename',
                        default => null,
                    })->placeholder('—'),
                TextEntry::make('country_code')
                    ->label('Country'),
                TextEntry::make('gender'),
                TextEntry::make('email_verified_at')
                    ->dateTime(),
                TextEntry::make('recovery_key_generated_at')
                    ->label('Recovery Key Generated')
                    ->state(fn (User $record): string => $record->getAttribute('recovery_key_generated_at') === null
                        ? 'No'
                        : 'Yes'),
                TextEntry::make('pending_recovery_key_change')
                    ->label('Pending Recovery Key Change')
                    ->state(fn (User $record): string => self::pendingRecoveryKeyChangeSummary($record)),
                TextEntry::make('latestLoginEvent.logged_in_at')
                    ->label('Last Login At')
                    ->state(fn (User $record) => $record
                        ->loadMissing('latestLoginEvent')
                        ->latestLoginEvent?->logged_in_at)
                    ->dateTime(),
                TextEntry::make('agreementAcceptances')
                    ->label('Accepted Required Agreements')
                    ->state(
                        fn (User $record): string => self::agreementSummary($record, AgreementRequirement::Required),
                    ),
                TextEntry::make('agreementPreferences')
                    ->label('Optional Agreement Preferences')
                    ->state(
                        fn (User $record): string => self::agreementSummary($record, AgreementRequirement::Optional),
                    ),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
                self::shopBalanceSection(),
            ]);
    }

    private static function shopBalanceSection(): Section
    {
        return Section::make(__('Item Shop'))
            ->key('shopBalance')
            ->description(fn (): string => app(ShopCurrencyLabel::class)->getName())
            ->visible(fn (): bool => (bool) config('item-shop.enabled') && ShopPointEntryResource::canViewAny())
            ->columnSpanFull()
            ->columns(2)
            ->schema(function (User $record): array {
                $balance = app(ShopPoints::class)->getBalance($record->id);

                return [
                    TextEntry::make('shop_points_available')
                        ->label(__('Available points'))->numeric()->state($balance['available']),
                    TextEntry::make('shop_points_reserved')
                        ->label(__('Reserved points'))->numeric()->state($balance['reserved']),
                ];
            })
            ->headerActions([fn (User $record) => ShopBalanceAdjustment::make($record)]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::PublicUsersView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return self::canAccess();
    }

    /** Link to a known public user only when the current administrator can open the account. */
    public static function getViewUrlForUserId(int $userId): ?string
    {
        return self::canAccess() ? self::getUrl('view', ['record' => $userId]) : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return self::canEditStatus();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            PublicUserStatus::PendingEmailVerification->value => 'Pending email verification',
            PublicUserStatus::Active->value => 'Active',
            PublicUserStatus::Suspended->value => 'Suspended',
            PublicUserStatus::Banned->value => 'Banned',
            PublicUserStatus::Deleted->value => 'Deleted',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function countryOptions(): array
    {
        $countries = config('countries', []);

        return is_array($countries) ? $countries : [];
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListPublicUsers::route('/'),
            'view' => ViewPublicUser::route('/{record}'),
            'edit' => EditPublicUser::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<class-string<RelationManager>|RelationGroup|RelationManagerConfiguration>
     */
    public static function getRelations(): array
    {
        return [
            RelationGroup::make('Account Activity', [
                LoginEventsRelationManager::class,
                EmailChangeHistoryRelationManager::class,
                RecoveryKeyChangeRequestsRelationManager::class,
                SupportTicketsRelationManager::class,
            ]),
            ShopOrdersRelationManager::class,
            PointPaymentsRelationManager::class,
            RelationGroup::make('Game Bans', [
                CurrentGameBanRelationManager::class,
                GameBanHistoryRelationManager::class,
            ]),
            GameCharactersRelationManager::class,
            GameCharacterOperationsRelationManager::class,
            GameCharacterHousesRelationManager::class,
        ];
    }

    public static function canEditStatus(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::PublicUsersModerate)
            || self::permissionChecker()->currentCan(AdminPermissionKey::PublicUsersStatusSuspend);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('latestLoginEvent');
    }

    /**
     * Apply date-range table filtering without changing the public user read model.
     *
     * @param  array<string, mixed>  $data
     */
    private static function applyCreatedAtFilter(Builder $query, array $data): Builder
    {
        return $query
            ->when($data['created_from'] ?? null, fn (Builder $query, string $date): Builder => $query
                ->whereDate('created_at', '>=', $date))
            ->when($data['created_until'] ?? null, fn (Builder $query, string $date): Builder => $query
                ->whereDate('created_at', '<=', $date));
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    /**
     * Summarize delayed recovery-key rotation state for admin review.
     */
    private static function pendingRecoveryKeyChangeSummary(User $record): string
    {
        $changeRequest = $record->recoveryKeyChangeRequests()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->latest('requested_at')
            ->first();

        if ($changeRequest === null) {
            return 'No';
        }

        $activatesAt = $changeRequest->getAttribute('activates_at');

        return 'Yes, activates at '.(
            $activatesAt instanceof Carbon ? $activatesAt->toDateTimeString() : 'unknown time'
        );
    }

    /**
     * Summarize the newest accepted or selected agreement versions without exposing full agreement bodies.
     */
    private static function agreementSummary(User $record, AgreementRequirement $requirement): string
    {
        $relation = $requirement === AgreementRequirement::Required
            ? $record->agreementAcceptances()
            : $record->agreementPreferences();

        $sortColumn = $requirement === AgreementRequirement::Required ? 'accepted_at' : 'changed_at';

        $summaries = $relation
            ->whereHas(
                'agreement',
                fn (Builder $query): Builder => $query->where('requirement', $requirement->value),
            )
            ->with(['agreement', 'agreementVersion'])
            ->get()
            ->sortByDesc($sortColumn)
            ->unique(fn ($item): mixed => $item->agreement?->key)
            ->map(function ($item): ?string {
                $agreementKey = $item->agreement?->key;

                if (! is_string($agreementKey) || $agreementKey === '') {
                    return null;
                }

                $version = $item->agreementVersion?->version;

                return is_string($version) && $version !== ''
                    ? "{$agreementKey} ({$version})"
                    : "{$agreementKey} (version unknown)";
            })
            ->filter()
            ->sort()
            ->values()
            ->all();

        return $summaries === [] ? 'None' : implode(', ', $summaries);
    }
}
