<?php

declare(strict_types=1);

namespace App\Filament\Resources\NavigationItems\Pages;

use App\Application\Content\PublicNavigationReader;
use App\Application\Localization\PublicLocaleRegistry;
use App\Filament\Resources\NavigationItems\NavigationItemResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class PreviewNavigation extends Page
{
    protected static string $resource = NavigationItemResource::class;

    protected static ?string $title = 'Preview navigation';

    protected string $view = 'filament.navigation.preview-page';

    public string $locale = '';

    public string $audience = 'guest';

    /** @SuppressWarnings("PHPMD.UnusedFormalParameter") Filament supplies route parameters. */
    public static function canAccess(array $parameters = []): bool
    {
        return NavigationItemResource::canViewAny();
    }

    public function mount(): void
    {
        $this->locale = app(PublicLocaleRegistry::class)->default();
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('back')->label('Back to navigation')->url(NavigationItemResource::getUrl())];
    }

    /** Use the same resolver and visibility rules as the public theme. */
    protected function getViewData(): array
    {
        $locales = app(PublicLocaleRegistry::class);
        $locale = $locales->supports($this->locale) ? $this->locale : $locales->default();

        return [
            'menus' => app(PublicNavigationReader::class)->menus($this->audience === 'authenticated', $locale),
            'regions' => config('navigation.menus', []),
            'locales' => $locales->all(),
        ];
    }
}
