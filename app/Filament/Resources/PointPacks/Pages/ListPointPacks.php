<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPacks\Pages;

use App\Filament\Resources\PointPacks\PointPackFormData;
use App\Filament\Resources\PointPacks\PointPackResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ListPointPacks extends ListRecords
{
    protected static string $resource = PointPackResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->createAnother(false)
                ->mutateDataUsing(
                    fn (array $data): array => app(PointPackFormData::class)->prepareValidatedData($data),
                ),
        ];
    }
}
