<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacterOperations\Pages;

use App\Filament\Resources\GameCharacterOperations\GameCharacterOperationResource;
use Filament\Resources\Pages\ListRecords;

final class ListGameCharacterOperations extends ListRecords
{
    protected static string $resource = GameCharacterOperationResource::class;
}
