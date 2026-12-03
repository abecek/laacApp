<?php

declare(strict_types=1);

namespace App\Filament\Resources\ShopProducts;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\ShopImages;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\ItemShop\ShopProductType;
use App\Filament\Forms\Components\MediaAssetPicker;
use App\Models\ItemShop\ShopProduct;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class ShopProductForm
{
    public static function fields(): array
    {
        return [
            TextInput::make('sku')->label('SKU')->required()->maxLength(80)
                ->helperText('A stable identifier for imports, e.g. health-potions.'),
            TextInput::make('name')->required()->maxLength(255),
            Textarea::make('description')->maxLength(4000)->columnSpanFull(),
            Select::make('type')->required()->options(self::types())->live(),
            Select::make('state')->required()->default('disabled')
                ->options(['active' => 'Active', 'paused' => 'Sales paused', 'disabled' => 'Hidden']),
            TextInput::make('price')->label('Price in points')->required()->integer()->minValue(1),
            TextInput::make('sort_order')->label(__('Sort order'))
                ->integer()->minValue(0)->maxValue(ShopProduct::MAX_SORT_ORDER)
                ->helperText(__('Leave blank to place the product after the last offer. Lower numbers appear first.')),
            Section::make(__('Offer images'))->schema([
                Checkbox::make('definition.shared_image')->label(__('Use the same image for both variants'))
                    ->helperText(__('The shared image also fills in any missing variant.'))
                    ->default(true)->formatStateUsing(fn (?bool $state): bool => $state ?? true)->live()
                    ->visible(self::isCosmetic(...))->columnSpanFull(),
                ...self::images('definition.'),
                self::previewImages('female', __('Female preview')),
                self::previewImages('male', __('Male preview')),
            ])->columns(2)->columnSpanFull(),
            TextInput::make('definition.container_id')->label('Package container ID')->integer()
                ->visible(fn (Get $get): bool => $get('type') === 'bundle')->required(),
            Repeater::make('definition.items')->label('Items')->schema([
                TextInput::make('id')->label('Game item ID')->integer()->required(),
                TextInput::make('name')->label('Item name')->required(),
                TextInput::make('count')->label('Quantity included')->integer()->default(1)->required(),
                TextInput::make('action_id')->label('Action ID')
                    ->helperText('Optional. Use an Action ID appropriate for the game server.'),
                ...self::images(''),
            ])->columns(2)->minItems(1)
                ->maxItems(fn (Get $get): int => $get('type') === 'item' ? 1 : 30)
                ->visible(fn (Get $get): bool => in_array($get('type'), ['item', 'bundle'], true))
                ->columnSpanFull(),
            TextInput::make('definition.days')->label('Premium days')->integer()->required()
                ->visible(fn (Get $get): bool => $get('type') === 'premium'),
            TextInput::make('definition.id')->label(__('Game mount ID'))->integer()->minValue(1)->maxValue(65535)
                ->required()->visible(fn (Get $get): bool => $get('type') === 'mount'),
            TextInput::make('definition.female_look_type')->label(__('Female outfit LookType ID'))->integer()
                ->minValue(1)->maxValue(65535)->required()
                ->helperText(fn (Get $get): ?string => filled($get('definition.id'))
                    ? __('Previous LookType ID (:id)', ['id' => (int) $get('definition.id')]) : null)
                ->visible(fn (Get $get): bool => in_array($get('type'), ['outfit', 'addon'], true)),
            TextInput::make('definition.male_look_type')->label(__('Male outfit LookType ID'))->integer()
                ->minValue(1)->maxValue(65535)->required()
                ->visible(fn (Get $get): bool => in_array($get('type'), ['outfit', 'addon'], true)),
            Select::make('definition.addon')->options([1 => 'First', 2 => 'Second', 3 => 'Both'])->required()
                ->visible(fn (Get $get): bool => $get('type') === 'addon'),
            Section::make('Promotion')->schema([
                TextInput::make('promotion_price')->label('Promotion price in points')->integer()->minValue(1),
                DateTimePicker::make('promotion_starts_at')->label('Starts at (UTC)')->timezone('UTC'),
                DateTimePicker::make('promotion_ends_at')->label('Ends at (UTC)')->timezone('UTC'),
                Textarea::make('promotion_description')->maxLength(2000)->columnSpanFull(),
            ])->columns(3)->collapsed()->columnSpanFull(),
        ];
    }

    /** @return array<string,string> */
    public static function types(): array
    {
        $types = [];
        foreach (ShopProductType::cases() as $type) {
            $types[$type->value] = $type->getLabel();
        }

        return $types;
    }

    private static function isCosmetic(Get $get): bool
    {
        return ShopProductType::tryFrom((string) $get('type'))?->isCosmetic() ?? false;
    }

    /** Show each optional variant only in separate-image mode. */
    private static function previewImages(string $sex, string $label): Section
    {
        return Section::make($label)->schema(self::images("definition.previews.{$sex}."))
            ->visible(fn (Get $get): bool => self::isCosmetic($get) && $get('definition.shared_image') === false);
    }

    private static function images(string $prefix): array
    {
        return [
            FileUpload::make($prefix.'image')->label('Upload image')->image()
                ->disk('local')->directory(ShopImages::DIRECTORY)->visibility('private')->maxSize(2048)
                ->acceptedFileTypes(['image/png', 'image/webp', 'image/gif', 'image/jpeg']),
            MediaAssetPicker::make($prefix.'media_asset')->label('Media library image')
                ->inDialog()
                ->visible(fn (): bool => app(AdminPermissionChecker::class)->currentCan(
                    AdminPermissionKey::ContentMediaView,
                )),
        ];
    }
}
