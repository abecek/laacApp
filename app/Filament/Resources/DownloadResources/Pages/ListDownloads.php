<?php

declare(strict_types=1);

namespace App\Filament\Resources\DownloadResources\Pages;

use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use App\Models\Downloads\DownloadResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ListDownloads extends ListRecords
{
    protected static string $resource = DownloadResourceResource::class;

    /** Keep upload visible even when the table has no resources yet. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Upload package')
                ->visible(fn (): bool => DownloadResourceResource::canUploadNewVersion())
                ->url(DownloadResourceResource::getUrl('upload')),
            CreateAction::make()->label('New resource')->createAnother(false)
                ->using(fn (array $data): DownloadResource => DownloadResourceResource::saveFromPanel(
                    null,
                    $data,
                    $this->getMountedActionSchema()?->getStatePath() ?? '',
                ))
                ->successRedirectUrl(fn (DownloadResource $record): string => DownloadResourceResource::getUrl(
                    'view',
                    ['record' => $record],
                )),
        ];
    }
}
