<?php

declare(strict_types=1);

namespace App\Application\Localization;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

final readonly class PublicLocalizationViewData
{
    public function __construct(
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
        private Repository $config,
    ) {}

    /**
     * Build switcher and indexable-page metadata without leaking route logic into Blade.
     *
     * @return array<string, mixed>
     */
    public function forRequest(Request $request, string $activeLocale): array
    {
        $switchOptions = [];

        foreach ($this->locales->all() as $locale => $definition) {
            $switchOptions[] = [
                ...$definition,
                'code' => $locale,
                'active' => $locale === $activeLocale,
                'url' => $this->urls->pathForRequest($request, $locale),
            ];
        }

        $route = $request->route();
        $routeName = $route instanceof Route ? $route->getName() : null;
        $routeName = is_string($routeName) && str_starts_with($routeName, 'localized.')
            ? substr($routeName, strlen('localized.'))
            : $routeName;
        $indexableRoutes = $this->config->get('public-localization.indexable_routes', []);
        $isIndexable = is_string($routeName)
            && is_array($indexableRoutes)
            && in_array($routeName, $indexableRoutes, true);

        return [
            'active' => [
                ...$this->locales->get($activeLocale),
                'code' => $activeLocale,
            ],
            'switch_options' => $switchOptions,
            'canonical' => $isIndexable ? $this->urls->forRequest($request, $activeLocale) : null,
            'alternates' => $isIndexable ? $this->alternates($request) : [],
        ];
    }

    /**
     * Build language alternatives plus the default-locale x-default URL.
     *
     * @return list<array{hreflang: string, url: string}>
     */
    private function alternates(Request $request): array
    {
        $alternates = [];

        foreach ($this->locales->all() as $locale => $definition) {
            $alternates[] = [
                'hreflang' => $definition['html_language'],
                'url' => $this->urls->forRequest($request, $locale),
            ];
        }

        $alternates[] = [
            'hreflang' => 'x-default',
            'url' => $this->urls->forRequest($request, $this->locales->default()),
        ];

        return $alternates;
    }
}
