<?php

declare(strict_types=1);

namespace App\Application\Localization;

use App\Application\Content\ContentMetaDescription;
use App\Application\Content\Data\PublicPostDetailData;
use App\Application\Content\SystemSeoMetadataReaderInterface;
use App\Application\Theme\PublicThemePreview;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

final readonly class PublicLocalizationViewData
{
    public function __construct(
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
        private Repository $config,
        private SystemSeoMetadataReaderInterface $seoMetadata,
        private ContentMetaDescription $descriptions,
        private PublicThemePreview $preview,
    ) {}

    /**
     * Build switcher and indexable-page metadata without leaking route logic into Blade.
     *
     * @return array<string, mixed>
     */
    public function forRequest(Request $request, string $activeLocale): array
    {
        $routeName = $this->baseRouteName($request);
        $seo = is_string($routeName)
            ? $this->seoMetadata->forRoute($routeName, $activeLocale)
            : null;
        $isIndexable = $this->isIndexableRequest($request)
            && ($seo === null || ($seo->isActive ?? true))
            && ($seo === null || ($seo->isIndexable ?? true));

        return [
            'active' => [
                ...$this->locales->get($activeLocale),
                'code' => $activeLocale,
            ],
            'switch_options' => $this->switchOptions($request, $activeLocale),
            'canonical' => $isIndexable ? $this->urls->forRequest($request, $activeLocale, withPreview: false) : null,
            'alternates' => $isIndexable ? $this->alternates($request) : [],
            'robots' => $this->robots($request, $isIndexable ? null : 'noindex, nofollow'),
            'seo_title' => $seo?->title,
            'meta_description' => $seo?->description,
        ];
    }

    /**
     * Replace generic route parameters with real per-locale content slugs and suppress fallback indexing.
     *
     * @return array<string, mixed>
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function forContent(
        Request $request,
        PublicPostDetailData $content,
        bool $fixedPath = false,
        ?string $descriptionBody = null,
    ): array {
        $activeLocale = $content->localization->requestedLocale;
        $viewData = $this->forRequest($request, $activeLocale);

        foreach ($viewData['switch_options'] as $index => $option) {
            $locale = $option['code'];
            $slug = $this->contentSlug($content, $locale);
            $viewData['switch_options'][$index]['url'] = $this->urls->pathForRequest(
                $request,
                $locale,
                $fixedPath ? [] : ['slug' => $slug],
            );
        }

        $resolvedLocale = $content->localization->resolvedLocale;
        $resolvedSlug = $this->contentSlug($content, $resolvedLocale);
        $viewData['canonical'] = $content->localization->seo->isIndexable
            ? $this->urls->forRequest($request, $resolvedLocale, $fixedPath ? [] : ['slug' => $resolvedSlug], withPreview: false)
            : null;
        $viewData['alternates'] = $content->localization->seo->isIndexable
            ? $this->contentAlternates($request, $content, $fixedPath)
            : [];
        $viewData['robots'] = $this->robots($request, $this->contentRobots($content));
        $viewData['seo_title'] = $content->localization->seo->title ?: $content->title;
        $viewData['meta_description'] = $this->contentDescription($content, $descriptionBody);

        return $viewData;
    }

    private function robots(Request $request, ?string $default): ?string
    {
        return $this->preview->theme($request) !== null ? PublicThemePreview::ROBOTS : $default;
    }

    private function contentRobots(PublicPostDetailData $content): ?string
    {
        return $content->localization->isFallback || ! $content->localization->seo->isIndexable
            ? 'noindex, follow'
            : null;
    }

    private function contentDescription(PublicPostDetailData $content, ?string $descriptionBody): ?string
    {
        return $content->localization->seo->description
            ?: $content->excerpt
            ?: $this->descriptions->fromBody($descriptionBody ?? $content->body);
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
                'url' => $this->urls->forRequest($request, $locale, withPreview: false),
            ];
        }

        $alternates[] = [
            'hreflang' => 'x-default',
            'url' => $this->urls->forRequest($request, $this->locales->default(), withPreview: false),
        ];

        return $alternates;
    }

    /** @return list<array{hreflang: string, url: string}> */
    private function contentAlternates(Request $request, PublicPostDetailData $content, bool $fixedPath): array
    {
        $alternates = [];

        foreach ($content->localization->indexableSlugs as $locale => $slug) {
            if (! $this->locales->supports($locale)) {
                continue;
            }

            $alternates[] = [
                'hreflang' => $this->locales->get($locale)['html_language'],
                'url' => $this->urls->forRequest($request, $locale, $fixedPath ? [] : ['slug' => $slug], withPreview: false),
            ];
        }

        $defaultSlug = $content->localization->indexableSlugs[$this->locales->default()] ?? null;

        if (is_string($defaultSlug)) {
            $alternates[] = [
                'hreflang' => 'x-default',
                'url' => $this->urls->forRequest(
                    $request,
                    $this->locales->default(),
                    $fixedPath ? [] : ['slug' => $defaultSlug],
                    withPreview: false,
                ),
            ];
        }

        return $alternates;
    }

    private function contentSlug(PublicPostDetailData $content, string $locale): string
    {
        return $content->localization->availableSlugs[$locale]
            ?? $content->localization->availableSlugs[$this->locales->fallback()]
            ?? $content->slug;
    }

    /** @return list<array<string, mixed>> */
    private function switchOptions(Request $request, string $activeLocale): array
    {
        $options = [];

        foreach ($this->locales->all() as $locale => $definition) {
            $options[] = [
                ...$definition,
                'code' => $locale,
                'active' => $locale === $activeLocale,
                'url' => $this->urls->pathForRequest($request, $locale),
            ];
        }

        return $options;
    }

    private function isIndexableRequest(Request $request): bool
    {
        $routeName = $this->baseRouteName($request);
        $indexableRoutes = $this->config->get('public-localization.indexable_routes', []);

        $paginated = ['characters.highscores', 'characters.online', 'characters.deaths'];
        if (in_array($routeName, $paginated, true) && $request->query() !== []) {
            return false;
        }

        return is_string($routeName)
            && is_array($indexableRoutes)
            && in_array($routeName, $indexableRoutes, true);
    }

    private function baseRouteName(Request $request): ?string
    {
        $route = $request->route();

        return public_route_base_name($route instanceof Route ? $route->getName() : null);
    }
}
