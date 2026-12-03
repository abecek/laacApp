<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Application\GameDriver\GameDriverConfiguration;
use App\Models\GameHouse\GameHouse;

final readonly class ShopDestination
{
    public function __construct(private GameDriverConfiguration $driver) {}

    /** Use the local world projection when available; the native receipt supplies the authoritative name. */
    public function getLabel(int $townId): string
    {
        $name = GameHouse::query()->where('server_key', $this->driver->serverKey())
            ->where('driver_key', $this->driver->activeDriverKey())
            ->where('driver_profile', $this->driver->profile())
            ->where('town_id', (string) $townId)
            ->whereNotNull('town_name')
            ->value('town_name');

        return is_string($name) && $name !== '' ? $name : '#'.$townId;
    }
}
