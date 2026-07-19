<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentEntries\Pages;

use App\Filament\Resources\ContentEntries\ContentEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class ListContentEntries extends ListRecords
{
    protected static string $resource = ContentEntryResource::class;

    /** @return array<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => ContentEntryResource::canCreate()),
        ];
    }
}
