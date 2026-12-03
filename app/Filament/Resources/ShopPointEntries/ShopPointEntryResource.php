<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopPointEntries;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\ShopPointEntries\Pages\ListShopPointEntries;
use App\Filament\Support\ShopNavigation;
use App\Filament\Support\ShopTableFilters;
use App\Models\ItemShop\ShopPointEntry;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopPointEntryResource extends Resource
{
    use ShopNavigation;

    protected static ?string $model = ShopPointEntry::class;

    protected static ?string $navigationLabel = 'Point ledger';

    protected static ?int $navigationSort = 30;

    private const array KIND_LABELS = [
        'reserve' => 'Reservation',
        'capture' => 'Purchase',
        'release' => 'Reservation release',
        'adjust' => 'Adjustment',
        'top_up' => 'Point top-up',
        'top_up_reversal' => 'Point top-up reversal',
        'top_up_restoration' => 'Point top-up restoration',
    ];

    public static function canViewAny(): bool
    {
        $permissions = app(AdminPermissionChecker::class);

        return $permissions->currentCan(AdminPermissionKey::ShopPointsAdjust)
            || $permissions->currentCan(AdminPermissionKey::ShopOrdersView);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('user_id')->label(__('LAAC account ID'))->searchable()->sortable()
                ->url(fn (ShopPointEntry $record): ?string => PublicUserResource::getViewUrlForUserId($record->user_id)),
            TextColumn::make('kind')->label(__('Operation type'))
                ->formatStateUsing(fn (string $state): string => __(self::KIND_LABELS[$state] ?? 'Adjustment')),
            TextColumn::make('balance_change')->label('Balance change'),
            TextColumn::make('reserved_change')->label('Reserved change'),
            TextColumn::make('shop_order_id')->label(__('Order ID'))->copyable(),
            TextColumn::make('shop_point_payment_id')->label(__('Payment ID'))->copyable()->toggleable(),
            TextColumn::make('reason')->wrap(),
            TextColumn::make('admin_user_id')->label(__('Admin ID')),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->filters([
            ShopTableFilters::numericId('user_id', __('LAAC account ID')),
            SelectFilter::make('kind')->label(__('Operation type'))
                ->options(array_map(fn (string $label): string => __($label), self::KIND_LABELS)),
            ShopTableFilters::text('shop_order_id', __('Order ID'), 26),
            ShopTableFilters::text('shop_point_payment_id', __('Payment ID'), 26),
            ShopTableFilters::numericId('admin_user_id', __('Admin ID')),
            ShopTableFilters::createdAt(),
        ])->filtersFormColumns(['default' => 1, 'sm' => 2])->filtersFormWidth(Width::TwoExtraLarge);
    }

    public static function getPages(): array
    {
        return ['index' => ListShopPointEntries::route('/')];
    }
}
