<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPacks;

use App\Application\ItemShop\Payments\PointPackCurrencies;
use App\Application\Localization\PublicLocaleRegistry;
use App\Models\ItemShop\ShopPointPack;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PointPackFormData
{
    public function __construct(private PublicLocaleRegistry $locales) {}

    /**
     * Fill the default language tab from the current pack name when no translation has been saved.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function getFormData(ShopPointPack $pack, array $data): array
    {
        $data['translations'] = ($pack->translations ?? []) + [
            $this->locales->default() => ['name' => $pack->name, 'description' => $pack->description],
        ];

        return $data;
    }

    /**
     * Preserve translations for disabled locales and convert validated prices to minor units for storage.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException If a caller supplies a price that has not passed validation.
     */
    public function prepareValidatedData(array $data, ?ShopPointPack $pack = null): array
    {
        $default = $data['translations'][$this->locales->default()];
        $data['name'] = $default['name'];
        $data['description'] = $default['description'] ?? null;
        $data['translations'] += $pack->translations ?? [];

        $data['amount'] = PointPackCurrencies::parseAmount((string) $data['amount']);
        $data['regional_prices'] = array_map(static function (array $price): array {
            $price['amount'] = PointPackCurrencies::parseAmount((string) $price['amount']);

            return $price;
        }, $data['regional_prices'] ?? []);

        return $data;
    }
}
