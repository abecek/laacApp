<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameBans\Pages;

use App\Filament\Resources\GameBanOperations\GameBanOperationResource;
use App\Filament\Resources\GameBans\GameBanResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListGameBans extends ListRecords
{
    protected static string $resource = GameBanResource::class;

    /**
     * @return list<Action>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [Action::make('journal')->label('Ban operation journal')->url(GameBanOperationResource::getUrl())];
    }
}
