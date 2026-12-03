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

    public function isOutfit(): bool
    {
        return $this === self::Outfit || $this === self::Addon;
    }

    public function isCosmetic(): bool
    {
        return $this->isOutfit() || $this === self::Mount;
    }

    /** Keep the original operation available for orders confirmed with a single LookType. */
    public function getLegacyOutfitOperation(): ?string
    {
        return match ($this) {
            self::Outfit => 'delivery.outfit.v1',
            self::Addon => 'delivery.addon.v1',
            default => null,
        };
    }

    public function getOperation(): string
    {
        return match ($this) {
            self::Item, self::Bundle => 'delivery.parcel.v1',
            self::Premium => 'delivery.premium.v2',
            self::Mount => 'delivery.mount.v1',
            self::Outfit => 'delivery.outfit.v2',
            self::Addon => 'delivery.addon.v2',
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
