<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPacks;

use App\Application\Auth\PublicPhoneCatalog;
use App\Application\ItemShop\Payments\PointPackCurrencies;
use App\Application\ItemShop\Payments\UniquePointPackCountries;
use App\Application\Localization\PublicLocaleRegistry;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class PointPackForm
{
    /** @return list<Component> */
    public static function getFields(): array
    {
        return [
            Tabs::make('Translations')->tabs(self::getTranslationTabs())->columnSpanFull(),
            TextInput::make('points')->required()->integer()->minValue(1)->maxValue(1_000_000_000),
            TextInput::make('sort_order')->label('Sort order')->required()->integer()
                ->minValue(0)->maxValue(1000000)->default(0),
            self::getCurrencyField('Default currency')->default(PointPackCurrencies::DEFAULT),
            self::getAmountField('Default price')
                ->helperText('Used when the buyer’s profile country is missing or has no regional price.'),
            Repeater::make('regional_prices')->label('Regional prices')->defaultItems(0)->reorderable(false)
                ->addActionLabel('Add regional price')
                ->helperText('LAAC selects a price from the buyer’s account country. Each country can appear once.')
                ->rule(new UniquePointPackCountries)
                ->schema([
                    Select::make('countries')->label('Countries')->multiple()->searchable()->required()
                        ->options(fn (): array => app(PublicPhoneCatalog::class)->countryOptions())->columnSpanFull(),
                    self::getCurrencyField('Currency'),
                    self::getAmountField('Price'),
                ])->columns(2)->columnSpanFull(),
            Toggle::make('is_active')->label('Available for purchase')->default(false),
        ];
    }

    /** @return list<Tab> */
    private static function getTranslationTabs(): array
    {
        $locales = app(PublicLocaleRegistry::class);
        $tabs = [];
        foreach ($locales->all() as $locale => $definition) {
            $tabs[] = Tab::make($definition['name'])->key($locale, isInheritable: false)->schema([
                TextInput::make("translations.{$locale}.name")->label('Name')->maxLength(120)
                    ->required($locales->isDefault($locale)),
                Textarea::make("translations.{$locale}.description")->label('Description')->maxLength(2000),
            ]);
        }

        return $tabs;
    }

    private static function getCurrencyField(string $label): Select
    {
        return Select::make('currency')->label($label)->required()->options(PointPackCurrencies::getOptions())->live();
    }

    private static function getAmountField(string $label): TextInput
    {
        return TextInput::make('amount')->label($label)
            ->suffix(fn (Get $get): string => strtoupper((string) $get('currency')))
            ->required()->numeric()->maxValue(10_000)->step(0.01)
            ->minValue(fn (Get $get): float => PointPackCurrencies::getMinimumAmount((string) $get('currency')) / 100)
            ->rules(['regex:'.PointPackCurrencies::AMOUNT_PATTERN])
            ->formatStateUsing(fn (?int $state): ?string => $state === null
                ? null : number_format($state / 100, 2, '.', ''));
    }
}
