<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopOrders;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\DispatchShopOrders;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\ItemShop\ShopOrderState;
use App\Domain\ItemShop\ShopProductType;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\ShopOrders\Pages\ListShopOrders;
use App\Filament\Support\ShopNavigation;
use App\Filament\Support\ShopTableFilters;
use App\Models\ItemShop\ShopOrder;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class ShopOrderResource extends Resource
{
    use ShopNavigation;

    protected static ?string $model = ShopOrder::class;

    protected static ?string $navigationLabel = 'Shop Orders';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'id';

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopOrdersView);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function table(Table $table): Table
    {
        $statuses = [];
        foreach (ShopOrderState::cases() as $state) {
            $statuses[$state->value] = __($state->getLabel());
        }

        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('id')->label(__('Order ID'))->searchable()->copyable(),
            TextColumn::make('user_id')->label(__('LAAC account ID'))->searchable()->sortable()
                ->url(self::getBuyerUrl(...)),
            TextColumn::make('character_name')->label(__('Recipient'))->searchable()->placeholder(__('Game account'))
                ->url(self::getBuyerUrl(...)),
            TextColumn::make('points')->sortable(),
            TextColumn::make('state')->badge()
                ->formatStateUsing(fn (ShopOrderState $state): string => __($state->getLabel())),
            TextColumn::make('result_code')->label(__('Result code'))->placeholder('—'),
            TextColumn::make('delivery_backend')->label(__('Delivery backend'))->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->filters([
            SelectFilter::make('state')->options($statuses),
            ShopTableFilters::numericId('user_id', __('LAAC account ID')),
            ShopTableFilters::text('account_id', __('Game account ID'), 100),
            ShopTableFilters::text('character_name', __('Recipient'), 100),
            ShopTableFilters::text('result_code', __('Result code'), 100),
            self::productFilter(),
            ShopTableFilters::createdAt(),
        ])->filtersFormColumns(['default' => 1, 'sm' => 2])->filtersFormWidth(Width::TwoExtraLarge)->recordActions([
            ViewAction::make(),
            Action::make('retry')->label('Retry delivery')->requiresConfirmation()
                ->visible(fn (ShopOrder $record): bool => $record->state === ShopOrderState::Retryable
                    && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopOrdersRetry))
                ->action(function (ShopOrder $record): void {
                    $permissions = app(AdminPermissionChecker::class);
                    $actor = $permissions->currentAdminUser();
                    abort_unless(
                        $actor !== null && $permissions->can($actor, AdminPermissionKey::ShopOrdersRetry),
                        403,
                    );
                    app(DispatchShopOrders::class)->retry($record->id, $actor->id);
                })->successNotificationTitle('Delivery queued again'),
        ]);
    }

    /** Match product criteria against the purchased line's snapshot. */
    private static function productFilter(): Filter
    {
        $types = [];
        foreach (ShopProductType::cases() as $type) {
            $types[$type->value] = __($type->getLabel());
        }
        $typeLabel = __('Product type');
        $skuLabel = __('Product SKU');

        return Filter::make('product')->schema([
            Select::make('type')->label($typeLabel)->options($types),
            TextInput::make('sku')->label($skuLabel)->maxLength(80),
        ])->columns(['default' => 1, 'sm' => 2])->columnSpanFull()
            ->query(fn (Builder $query, array $data): Builder => self::applyProductFilter($query, $data))
            ->indicateUsing(fn (array $data): array => array_filter([
                is_string($data['type'] ?? null) && isset($types[$data['type']])
                    ? Indicator::make($typeLabel.': '.$types[$data['type']])->removeField('type') : null,
                is_string($data['sku'] ?? null) && filled($data['sku'])
                    ? Indicator::make($skuLabel.': '.$data['sku'])->removeField('sku') : null,
            ]));
    }

    /** @param  array<string, mixed>  $data */
    private static function applyProductFilter(Builder $query, array $data): Builder
    {
        $type = $data['type'] ?? '';
        $sku = $data['sku'] ?? '';
        if (! is_string($type) || ! is_string($sku) || mb_strlen($sku) > 80) {
            return $query->whereRaw('1 = 0');
        }

        $sku = trim($sku);
        if ($type === '' && $sku === '') {
            return $query;
        }

        return $query->whereHas('lines', fn (Builder $lines): Builder => $lines
            ->when($type !== '', fn (Builder $lines): Builder => $lines->where('type', $type))
            ->when($sku !== '', fn (Builder $lines): Builder => $lines->where('sku', $sku)));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('character_name')->label(__('Recipient'))->placeholder(__('Game account'))
                ->url(self::getBuyerUrl(...)),
            TextEntry::make('account_id')->label(__('Game account'))->copyable(),
            TextEntry::make('lines.name')->label('Product')->listWithLineBreaks(),
            TextEntry::make('lines.quantity')->label('Offer quantity')->listWithLineBreaks(),
            TextEntry::make('points'),
            TextEntry::make('town_id')->label('Town ID')->placeholder('—'),
            TextEntry::make('delivery_backend')->label(__('Delivery backend')),
            TextEntry::make('attempts'),
            TextEntry::make('bridge_operation_id')->label('Last GameBridge request')->copyable()->placeholder('—'),
            TextEntry::make('result_code')->placeholder('—'),
            TextEntry::make('mail.error')->label('Email delivery')->placeholder('—'),
            TextEntry::make('deliveryAttempts.bridge_operation_id')->label('Delivery requests')->listWithLineBreaks(),
            TextEntry::make('deliveryAttempts.command.result_code')->label('Attempt results')->listWithLineBreaks(),
            TextEntry::make('deliveryAttempts.command.last_error')->label('Bridge errors')->listWithLineBreaks(),
        ]);
    }

    /** Resolve the purchaser from the order even when the recipient is a game account. */
    private static function getBuyerUrl(ShopOrder $record): ?string
    {
        return PublicUserResource::getViewUrlForUserId($record->user_id);
    }

    public static function getPages(): array
    {
        return ['index' => ListShopOrders::route('/')];
    }
}
