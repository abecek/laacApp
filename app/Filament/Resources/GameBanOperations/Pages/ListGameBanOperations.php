<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameBanOperations\Pages;

use App\Filament\Resources\GameBanOperations\GameBanOperationResource;
use Filament\Resources\Pages\ListRecords;

class ListGameBanOperations extends ListRecords
{
    protected static string $resource = GameBanOperationResource::class;
}
