<?php

declare(strict_types=1);

namespace App\Filament\Resources\NavigationSections\Pages;

use App\Filament\Resources\NavigationItems\NavigationItemResource;
use App\Filament\Resources\NavigationSections\NavigationSectionResource;
use App\Models\Content\NavigationSection;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ListNavigationSections extends ListRecords
{
    protected static string $resource = NavigationSectionResource::class;

    protected static ?string $title = 'Navigation sections & panels';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('Back to navigation')->url(NavigationItemResource::getUrl()),
            CreateAction::make()->label('Add section or panel')->createAnother(false)
                ->using(fn (array $data): NavigationSection => NavigationSectionResource::save(
                    null, $data, $this->getMountedActionSchema()?->getStatePath() ?? '',
                )),
        ];
    }
}
