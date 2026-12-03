<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopProducts;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\ManageShopProducts;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\ShopProducts\Pages\ListShopProducts;
use App\Filament\Support\ShopNavigation;
use App\Models\ItemShop\ShopProduct;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class ShopProductResource extends Resource
{
    use ShopNavigation;

    protected static ?string $model = ShopProduct::class;

    protected static ?string $navigationLabel = 'Shop Products';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopProductsManage);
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
        return $schema->components(ShopProductForm::fields());
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->columns([
            TextColumn::make('sort_order')->label(__('Sort order'))->sortable(),
            TextColumn::make('sku')->label('SKU')->searchable()->sortable(),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('type')->formatStateUsing(fn ($state): string => $state->getLabel()),
            TextColumn::make('price')->label('Price in points')->sortable(),
            TextColumn::make('state')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                'active' => 'Active',
                'paused' => 'Sales paused',
                default => 'Hidden',
            }),
        ])->filters([SelectFilter::make('type')->options(ShopProductForm::types())])
            ->recordActions([
                ShopCatalogActions::export('exportProduct'),
                EditAction::make()->using(fn (ShopProduct $record, array $data, ListShopProducts $livewire): ShopProduct => self::save($record, $data, $livewire->getShopActionStatePath())),
            ]);
    }

    /** @param array<string, mixed> $data */
    public static function save(?ShopProduct $record, array $data, string $statePath): ShopProduct
    {
        $actor = app(AdminPermissionChecker::class)->currentAdminUser();
        abort_if($actor === null, 403);

        try {
            return app(ManageShopProducts::class)->save($actor, $record, $data);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[$statePath === '' ? $field : "$statePath.$field"] = $messages;
            }
            throw ValidationException::withMessages($errors);
        } catch (QueryException $exception) {
            report($exception);
            Notification::make()->danger()->title('Could not save the product')
                ->body('Your changes are still in the form. Try again.')->send();

            throw new Halt;
        }
    }

    public static function getPages(): array
    {
        return ['index' => ListShopProducts::route('/')];
    }
}
