<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPacks;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\ViewModels\PointPaymentPrice;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\PointPacks\Pages\ListPointPacks;
use App\Filament\Support\ShopNavigation;
use App\Models\ItemShop\ShopPointPack;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class PointPackResource extends Resource
{
    use ShopNavigation;

    protected static ?string $model = ShopPointPack::class;

    protected static ?string $navigationLabel = 'Point Packs';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopPointPacksManage);
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(PointPackForm::getFields());
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->columns([
            TextColumn::make('sort_order')->sortable(),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('points')->sortable(),
            TextColumn::make('amount')->label('Default price')->sortable()
                ->formatStateUsing(fn (int $state, ShopPointPack $record): string => PointPaymentPrice::format($state, $record->currency)),
            IconColumn::make('is_active')->label('Available')->boolean(),
        ])->recordActions([
            EditAction::make()
                ->mutateRecordDataUsing(
                    fn (array $data, ShopPointPack $record): array => app(PointPackFormData::class)
                        ->getFormData($record, $data),
                )
                ->mutateDataUsing(
                    fn (array $data, ShopPointPack $record): array => app(PointPackFormData::class)
                        ->prepareValidatedData($data, $record),
                ),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPointPacks::route('/')];
    }
}
