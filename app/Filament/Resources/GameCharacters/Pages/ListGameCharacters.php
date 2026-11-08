<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameCharacters\Pages;

use App\Filament\Resources\GameCharacters\GameCharacterResource;
use Filament\Resources\Pages\ListRecords;

class ListGameCharacters extends ListRecords
{
    protected static string $resource = GameCharacterResource::class;
}
