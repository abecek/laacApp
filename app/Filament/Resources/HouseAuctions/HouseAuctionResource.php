<?php

declare(strict_types=1);

namespace App\Filament\Resources\HouseAuctions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameHouse\Auctions\CancelHouseAuction;
use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Application\GameHouse\Auctions\ManageHouseSale;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameHouse\HouseAuctionException;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\HouseAuctions\Pages\ListHouseAuctions;
use App\Filament\Resources\HouseAuctions\Pages\ViewHouseAuction;
use App\Filament\Resources\HouseAuctions\RelationManagers\ActionsRelationManager;
use App\Filament\Resources\HouseAuctions\RelationManagers\HoldsRelationManager;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Tables\Columns\CopyableIdentifierColumn;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Throwable;
use UnitEnum;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") @SuppressWarnings("PHPMD.StaticAccess") */
final class HouseAuctionResource extends Resource
{
    protected static ?string $model = HouseAuction::class;

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'House Auctions';

    protected static ?int $navigationSort = 39;

    /** @return Builder<HouseAuction> */
    public static function getEloquentQuery(): Builder
    {
        return HouseAuction::query()->whereIn('house_id', GameHouse::query()
            ->where(app(HouseConfiguration::class)->getScope())->select('id'));
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->addSelect(['bridge_operation_id' => HouseAuctionAction::query()
                ->select('bridge_operation_id')
                ->whereColumn('auction_id', 'house_auctions.id')
                ->whereNotNull('bridge_operation_id')
                ->orderByDesc('id')
                ->limit(1)]))
            ->columns([
                TextColumn::make('id')->sortable(),
                CopyableIdentifierColumn::bridgeCommand(),
                TextColumn::make('market')->label('Market')
                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
                TextColumn::make('house.name')->searchable()->label('House')->url(function (HouseAuction $record): string {
                    return GameHouseResource::getUrl('view', ['record' => $record->house_id]);
                }),
                TextColumn::make('state')->badge()
                    ->formatStateUsing(fn (string $state): string => HouseAuctionLabels::state($state)),
                TextColumn::make('ends_at')->label('Ends (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC')->sortable(),
                TextColumn::make('result_code')->label('Result')->placeholder('—'),
                TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
            ])->filters([SelectFilter::make('state')->options(self::getStateOptions()),
                SelectFilter::make('market')->options(['primary' => 'Primary', 'resale' => 'Resale'])])
            ->recordActions([
                ActionGroup::make([ViewAction::make(), self::getApproveAction(), self::getCancelAction()])
                    ->label('Actions')->icon('heroicon-m-chevron-down')->button()->color('gray'),
            ])
            ->defaultSort('id', 'desc')->paginated([25, 50, 100]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([Section::make('Auction')->schema([
            TextEntry::make('house.name')->url(fn (HouseAuction $record): string => GameHouseResource::getUrl(
                'view', ['record' => $record->house_id],
            )),
            TextEntry::make('state')->formatStateUsing(fn (string $state): string => HouseAuctionLabels::state($state)),
            TextEntry::make('started_at')->dateTime('Y-m-d H:i')->timezone('UTC')->label('Started (UTC)'),
            TextEntry::make('ends_at')->dateTime('Y-m-d H:i')->timezone('UTC')->label('Ends (UTC)'),
            TextEntry::make('terms.minimumPrice')->label('Starting price')->numeric(),
            TextEntry::make('listing_fee.amount')->label('Listing fee (gold)')->numeric()->placeholder('—'),
            TextEntry::make('buy_now_price')->label('Buy Now')->numeric()->placeholder('—'),
            TextEntry::make('listing_revision')->label('Listing revision')->numeric(),
            TextEntry::make('sellerUser.nickname')->label('Listed by')->placeholder('—')
                ->visible(fn (HouseAuction $record): bool => $record->market === 'resale'
                    && PublicUserResource::canAccess())
                ->url(fn (HouseAuction $record): ?string => self::getParticipantUrl($record->sellerUser)),
            TextEntry::make('leadingHold.user.nickname')->label('Leading bidder or buyer')->placeholder('—')
                ->visible(fn (): bool => PublicUserResource::canAccess())
                ->url(fn (HouseAuction $record): ?string => self::getParticipantUrl($record->leadingHold?->user)),
            TextEntry::make('terms.minimumLevel')->label('Minimum level'),
            TextEntry::make('terms.premiumRequired')->label('Premium required')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
            TextEntry::make('result_code')->placeholder('—'),
        ])->columns(2)->columnSpanFull()]);
    }

    private static function getParticipantUrl(?User $user): ?string
    {
        return $user === null || ! PublicUserResource::canView($user)
            ? null : PublicUserResource::getUrl('view', ['record' => $user->id]);
    }

    public static function getCancelAction(): Action
    {
        return Action::make('cancelAuction')->label('Cancel auction')->requiresConfirmation()
            ->schema([Textarea::make('reason')->required()->maxLength(1000)])
            ->visible(fn (HouseAuction $record): bool => $record->pending_command_id === null
                && in_array($record->state, ['awaiting_bid', 'open', 'awaiting_approval'], true)
                && app(AdminPermissionChecker::class)->currentCan($record->market === 'resale'
                    ? AdminPermissionKey::GameHouseSalesManage : AdminPermissionKey::GameHouseAuctionsManage))
            ->action(function (HouseAuction $record, array $data): void {
                try {
                    app(CancelHouseAuction::class)->cancel($record->id, (string) $data['reason']);
                    Notification::make()->title('Auction cancelled; held funds await confirmed refunds.')
                        ->success()->send();
                } catch (HouseAuctionException $exception) {
                    Notification::make()->title($exception->getMessage())->warning()->send();
                }
            });
    }

    /** Allow revision-bound approval only to the dedicated permission. */
    public static function getApproveAction(): Action
    {
        return Action::make('approveHouseSale')->label('Approve guild house sale')->requiresConfirmation()
            ->schema([Hidden::make('revision'), Textarea::make('reason')->maxLength(1000)])
            ->fillForm(fn (HouseAuction $record): array => ['revision' => $record->listing_revision])
            ->visible(fn (HouseAuction $record): bool => $record->state === 'awaiting_approval'
                && config('game-houses.enabled') && config('game-houses.mode') === 'read_write'
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameHouseSalesApprove))
            ->action(
                /**
                 * Report market or bridge rejections without hiding unexpected failures.
                 *
                 * @throws AuthorizationException If approval permission was revoked.
                 * @throws GameDriverOperationException If the active game driver cannot initialize.
                 * @throws InvalidArgumentException If the source scope or sale mode is invalid.
                 * @throws ModelNotFoundException If an auction or owner disappears.
                 * @throws QueryException If approval or synchronization diagnostics cannot be persisted.
                 * @throws JsonEncodingException If the guild activity payload cannot be encoded.
                 * @throws Throwable If a transaction or notification lifecycle hook fails.
                 */
                function (HouseAuction $record, array $data): void {
                    try {
                        app(ManageHouseSale::class)->approve(
                            $record->id, (int) $data['revision'], (string) ($data['reason'] ?? ''),
                        );
                        Notification::make()->title('Guild house sale approved.')->success()->send();
                    } catch (HouseAuctionException|GameBridgeException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();
                    }
                },
            );
    }

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameHousesView);
    }

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") Filament's authorization contract passes the record. */
    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListHouseAuctions::route('/'), 'view' => ViewHouseAuction::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [HoldsRelationManager::class, ActionsRelationManager::class];
    }

    /** @return array<string, string> */
    private static function getStateOptions(): array
    {
        $states = [];
        foreach (['awaiting_bid', 'awaiting_approval', 'awaiting_listing_fee', 'open', 'settling', 'refunding', 'settled', 'expired',
            'cancelled', 'attention'] as $state) {
            $states[$state] = HouseAuctionLabels::state($state);
        }

        return $states;
    }
}
