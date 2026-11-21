<?php

declare(strict_types=1);

namespace App\Filament\Resources\HouseAuctions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameHouse\Auctions\CancelHouseAuction;
use App\Application\GameHouse\Auctions\HouseAuctionLabels;
use App\Application\GameHouse\HouseConfiguration;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameHouse\HouseAuctionException;
use App\Filament\Resources\GameHouses\GameHouseResource;
use App\Filament\Resources\HouseAuctions\Pages\ListHouseAuctions;
use App\Filament\Resources\HouseAuctions\Pages\ViewHouseAuction;
use App\Filament\Resources\HouseAuctions\RelationManagers\ActionsRelationManager;
use App\Filament\Resources\HouseAuctions\RelationManagers\HoldsRelationManager;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseAuction;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
        return $table->columns([
            TextColumn::make('id')->sortable(),
            TextColumn::make('house.name')->searchable()->label('House')->url(function (HouseAuction $record): string {
                return GameHouseResource::getUrl('view', ['record' => $record->house_id]);
            }),
            TextColumn::make('state')->badge()
                ->formatStateUsing(fn (string $state): string => HouseAuctionLabels::state($state)),
            TextColumn::make('ends_at')->label('Ends (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC')->sortable(),
            TextColumn::make('result_code')->label('Result')->placeholder('—'),
            TextColumn::make('created_at')->label('Created (UTC)')->dateTime('Y-m-d H:i')->timezone('UTC'),
        ])->filters([SelectFilter::make('state')->options(self::getStateOptions())])
            ->recordActions([ViewAction::make(), self::getCancelAction()])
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
            TextEntry::make('terms.minimumLevel')->label('Minimum level'),
            TextEntry::make('terms.premiumRequired')->label('Premium required')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
            TextEntry::make('result_code')->placeholder('—'),
        ])->columns(2)->columnSpanFull()]);
    }

    public static function getCancelAction(): Action
    {
        return Action::make('cancelAuction')->label('Cancel auction')->requiresConfirmation()
            ->schema([Textarea::make('reason')->required()->maxLength(1000)])
            ->visible(fn (HouseAuction $record): bool => $record->pending_command_id === null
                && in_array($record->state, ['awaiting_bid', 'open'], true)
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameHouseAuctionsManage))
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
        foreach (['awaiting_bid', 'open', 'settling', 'refunding', 'settled', 'cancelled', 'attention'] as $state) {
            $states[$state] = HouseAuctionLabels::state($state);
        }

        return $states;
    }
}
