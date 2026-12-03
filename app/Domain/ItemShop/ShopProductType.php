<?php

declare(strict_types=1);

namespace App\Domain\ItemShop;

enum ShopProductType: string
{
    case Item = 'item';
    case Bundle = 'bundle';
    case Premium = 'premium';
    case Mount = 'mount';
    case Outfit = 'outfit';
    case Addon = 'addon';

    public function isParcel(): bool
    {
        return $this === self::Item || $this === self::Bundle;
    }

    public function isRepeatable(): bool
    {
        return $this->isParcel() || $this === self::Premium;
    }

    public function requiresCharacter(): bool
    {
        return $this !== self::Premium;
    }

    public function getOperation(): string
    {
        return match ($this) {
            self::Item, self::Bundle => 'delivery.parcel.v1',
            self::Premium => 'delivery.premium.v2',
            self::Mount => 'delivery.mount.v1',
            self::Outfit => 'delivery.outfit.v1',
            self::Addon => 'delivery.addon.v1',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Item => 'Item',
            self::Bundle => 'Bundle',
            self::Premium => 'Premium Time',
            self::Mount => 'Mount',
            self::Outfit => 'Outfit',
            self::Addon => 'Addon',
        };
    }
}
