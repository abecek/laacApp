<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameHouses\Pages;

use App\Filament\Resources\GameHouses\GameHouseResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

final class ViewGameHouse extends ViewRecord
{
    protected static string $resource = GameHouseResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
