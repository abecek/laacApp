<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentCategories\Pages;

use App\Filament\Resources\ContentCategories\ContentCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class ListContentCategories extends ListRecords
{
    protected static string $resource = ContentCategoryResource::class;

    /** @return array<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => ContentCategoryResource::canCreate()),
        ];
    }
}
