<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameBridgeOperations\Pages;

use App\Filament\Resources\GameBridgeOperations\GameBridgeOperationResource;
use Filament\Resources\Pages\ListRecords;

final class ListGameBridgeOperations extends ListRecords
{
    protected static string $resource = GameBridgeOperationResource::class;
}
