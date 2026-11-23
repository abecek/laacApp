<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\HouseQueries;
use App\Application\GameHouse\ReadAdminHouseOwners;
use App\Application\GameHouse\Rent\HouseRentConfiguration;
use App\Application\GameHouse\Rent\SetHouseRent;
use App\Application\GameHouse\ViewModels\HouseRentLabels;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\GameGuilds\GameGuildResource;
use App\Filament\Resources\GameHouses\Pages\EditGameHouse;
use App\Filament\Resources\GameHouses\Pages\ListGameHouses;
use App\Filament\Resources\GameHouses\Pages\ViewGameHouse;
use App\Filament\Resources\GameHouses\RelationManagers\AuctionActionsRelationManager;
use App\Filament\Resources\GameHouses\RelationManagers\AuctionsRelationManager;
use App\Filament\Resources\GameHouses\RelationManagers\RentAttemptsRelationManager;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\GameHouse\GameHouse;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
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
use UnitEnum;

/**
 * Schemas are UI composition only; all edits pass through the audited metadata action.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class GameHouseResource extends Resource
{
    protected static ?string $model = GameHouse::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Houses';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 38;

    /** @return Builder<GameHouse> */
    public static function getEloquentQuery(): Builder
    {
        return app(ReadAdminHouseOwners::class)->withNames(
            GameHouse::query()->where(app(HouseConfiguration::class)->getScope()),
        );
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('external_id')->label('TFS house ID'),
            TextColumn::make('town_name')->label('Town')->state(
                fn (GameHouse $record): string => app(HouseQueries::class)->getTown($record))
                ->sortable(query: fn (Builder $query, string $direction): Builder => app(HouseQueries::class)
                    ->orderByTown($query, $direction)),
            TextColumn::make('local_type')->label('Type')->state(
                fn (GameHouse $record): string => app(HouseQueries::class)->getType($record)),
            TextColumn::make('owner_kind')->label('Owner type'),
            TextColumn::make('owner_id')->label('TFS owner ID')->placeholder('—'),
            TextColumn::make('owner_character_name')->label('Owner character')->placeholder('—')
                ->url(self::getOwnerCharacterUrl(...))
                ->searchable(query: fn (Builder $query, string $search): Builder => app(ReadAdminHouseOwners::class)
                    ->search($query, $search)),
            TextColumn::make('owning_guild_name')->label('Owning guild')->placeholder('—'),
            TextColumn::make('size')->numeric()->sortable(),
            TextColumn::make('effective_rent')->label('Rent')
                ->state(fn (GameHouse $record): int => $record->getEffectiveRent())->numeric()
                ->sortable(query: fn (Builder $query, string $direction): Builder => app(HouseQueries::class)
                    ->orderByRent($query, $direction)),
            TextColumn::make('activeRentBill.state')->label('Rent status')->badge()->placeholder('—')
                ->formatStateUsing(HouseRentLabels::getStateLabel(...)),
            TextColumn::make('next_rent_collection')->label('Next rent / retry (UTC)')->placeholder('—')
                ->state(self::getNextRentCollectionAt(...))
                ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i', $state)),
            TextColumn::make('observed_at')->dateTime('Y-m-d H:i')->timezone('UTC')->label('Last sync (UTC)'),
            TextColumn::make('source_missing_at')->dateTime('Y-m-d H:i')->timezone('UTC')
                ->label('Source missing (UTC)'),
        ])->filters([
            SelectFilter::make('town_id')->label('Town')->options(fn (): array => app(HouseQueries::class)->getTowns()),
            SelectFilter::make('local_type')->label('Local type')->options(['house' => 'House',
                'guild_house' => 'Guild house']),
            Filter::make('size')->label('Size (sqm)')->schema([
                TextInput::make('minimum')->label('Size from (sqm)')->numeric()->integer()
                    ->minValue(0)->maxValue(4_294_967_295),
                TextInput::make('maximum')->label('Size to (sqm)')->numeric()->integer()
                    ->minValue(0)->maxValue(4_294_967_295),
            ])->query(fn (Builder $query, array $data): Builder => app(HouseQueries::class)
                ->inSizeRange($query, $data['minimum'] ?? null, $data['maximum'] ?? null))
                ->indicateUsing(fn (array $data): array => array_filter([
                    is_scalar($data['minimum'] ?? null) && $data['minimum'] !== ''
                        ? 'Size from: '.$data['minimum'].' sqm' : null,
                    is_scalar($data['maximum'] ?? null) && $data['maximum'] !== ''
                        ? 'Size to: '.$data['maximum'].' sqm' : null,
                ])),
            Filter::make('rent_overdue')->label('Overdue rent')->query(fn (Builder $query): Builder => $query
                ->whereHas('activeRentBill', fn (Builder $bills): Builder => $bills
                    ->whereIn('state', ['overdue', 'review', 'awaiting_repossession']))),
            TernaryFilter::make('owner_id')->label('Occupied')->nullable(),
            TernaryFilter::make('source_missing_at')->label('Missing from source')->nullable(),
        ])->recordActions([ViewAction::make(), EditAction::make()])->defaultSort('name')->paginated([25, 50, 100]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('local_type')->label('House type')->options(['house' => 'House',
                'guild_house' => 'Guild house'])->required()
                ->disabled(fn (GameHouse $record): bool => $record->source_type !== null),
            TextInput::make('rent_override')->label('Rent override')->integer()->minValue(0)
                ->maxValue(SetHouseRent::MAXIMUM)
                ->dehydrateStateUsing(fn (?float $state): ?int => $state === null ? null : (int) $state)
                ->helperText('Leave blank to use TFS rent. Enter zero to waive rent.'),
            Textarea::make('reason')->label('Audit reason (optional)')->maxLength(1000)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([Section::make('House')->schema([
            TextEntry::make('name'), TextEntry::make('external_id')->label('TFS house ID'),
            TextEntry::make('town_name')->label('Town')->state(
                fn (GameHouse $record): string => app(HouseQueries::class)->getTown($record)),
            TextEntry::make('local_type')->label('Type')->state(
                fn (GameHouse $record): string => app(HouseQueries::class)->getType($record)),
            TextEntry::make('owner_kind'), TextEntry::make('owner_id')->placeholder('—'),
            TextEntry::make('owner_character_name')->label('Owner character')->placeholder('—')
                ->url(self::getOwnerCharacterUrl(...)),
            TextEntry::make('owning_guild_name')->label('Owning guild')->placeholder('—')
                ->url(self::getOwningGuildUrl(...)),
            IconEntry::make('market_held')->label('Market hold')->boolean(),
            TextEntry::make('size'), TextEntry::make('beds'), TextEntry::make('rent')->label('TFS rent')->numeric(),
            TextEntry::make('rent_override')->label('Rent override')->numeric()->placeholder('Inherited'),
            TextEntry::make('effective_rent')->label('Effective rent')
                ->state(fn (GameHouse $record): int => $record->getEffectiveRent())->numeric(),
            TextEntry::make('activeRentBill.state')->label('Rent status')->badge()->placeholder('—')
                ->formatStateUsing(HouseRentLabels::getStateLabel(...)),
            TextEntry::make('activeRentBill.amount')->label('Open rent bill')->numeric()->placeholder('—'),
            TextEntry::make('guild_repossession')->hiddenLabel()
                ->state('Guild house repossession is awaiting TFS confirmation.')
                ->visible(fn (GameHouse $record): bool => $record->activeRentBill?->state === 'review'
                    && $record->possessionCases()->where('reason', 'guild_rent')->where('state', 'pending')->exists()),
            TextEntry::make('activeRentBill.protected_until')->label('Rent protection ends (UTC)')->placeholder('—')
                ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i', $state)),
            TextEntry::make('premium_protection_ends_at')->label('Premium protection ends (UTC)')
                ->visible(fn (GameHouse $record): bool => app(HouseRentConfiguration::class)
                    ->isOwnershipPremiumRequired()
                    && ($record->source_type ?? $record->local_type) === 'guild_house')
                ->state(fn (ViewGameHouse $livewire): ?int => $livewire->guildPremiumView['case']?->protected_until)
                ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i', $state))
                ->placeholder('—'),
            TextEntry::make('activeRentBill.due_at')->label('Current rent bill due date (UTC)')
                ->visible(fn (GameHouse $record): bool => $record->activeRentBill !== null)
                ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i', $state)),
            TextEntry::make('next_rent_collection')
                ->label(fn (GameHouse $record): string => $record->activeRentBill === null
                    ? 'Next rent (UTC)' : 'Next collection attempt (UTC)')
                ->state(self::getNextRentCollectionAt(...))
                ->placeholder(fn (GameHouse $record): string => $record->activeRentBill === null
                    ? '—' : 'No attempt scheduled')
                ->formatStateUsing(fn (int $state): string => gmdate('Y-m-d H:i', $state)),
            TextEntry::make('observed_at')->dateTime('Y-m-d H:i')->timezone('UTC')->label('Last sync (UTC)'),
            TextEntry::make('source_missing_at')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->columns(['sm' => 2])->columnSpanFull(),
            Section::make('Guild house premium')
                ->visible(fn (ViewGameHouse $livewire): bool => $livewire->guildPremiumView['case'] !== null)
                ->schema([
                    ViewEntry::make('guildPremium')->hiddenLabel()->view('filament.game-houses.guild-premium')
                        ->viewData(fn (ViewGameHouse $livewire): array => $livewire->guildPremiumView),
                ])
                ->columnSpanFull(),
            Section::make('Market hold review')
                ->visible(fn (GameHouse $record): bool => $record->market_held)
                ->schema([ViewEntry::make('marketHoldReview')->hiddenLabel()
                    ->view('filament.game-houses.market-hold-review')])
                ->columnSpanFull(),
        ]);
    }

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameHousesView);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny() && $record->getAttribute('source_missing_at') === null
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameHousesManage);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            AuctionsRelationManager::class,
            AuctionActionsRelationManager::class,
            RentAttemptsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListGameHouses::route('/'), 'view' => ViewGameHouse::route('/{record}'),
            'edit' => EditGameHouse::route('/{record}/edit')];
    }

    /** Link to the source-scoped guild when the current administrator can view guilds. */
    public static function getOwningGuildUrl(GameHouse $house): ?string
    {
        $guildId = $house->getAttribute('owning_guild_id');

        return $guildId !== null && GameGuildResource::canViewAny()
            ? GameGuildResource::getUrl('view', ['record' => $guildId])
            : null;
    }

    /** Once a bill exists, use its retry schedule for the next collection date. */
    private static function getNextRentCollectionAt(GameHouse $record): ?int
    {
        $bill = $record->activeRentBill;

        return $bill === null ? $record->next_rent_at : $bill->next_attempt_at;
    }

    /** Link to the account only when the character is linked and this admin can view public users. */
    private static function getOwnerCharacterUrl(GameHouse $record): ?string
    {
        return $record->owner_public_user_id !== null && PublicUserResource::canAccess()
            ? PublicUserResource::getUrl('view', ['record' => $record->owner_public_user_id])
            : null;
    }
}
