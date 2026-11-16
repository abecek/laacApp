<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\Pages;

use App\Filament\Resources\GameHouses\GameHouseResource;
use Filament\Resources\Pages\ListRecords;

final class ListGameHouses extends ListRecords
{
    protected static string $resource = GameHouseResource::class;
}
