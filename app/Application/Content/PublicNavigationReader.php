<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Downloads\DownloadsPage;
use App\Application\ItemShop\ShopCatalog;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Models\Content\ContentEntryTranslation;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationItemTranslation;
use App\Models\Content\NavigationMenu;
use App\Models\Content\NavigationSection;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class PublicNavigationReader
{
    public function __construct(
        private NavigationCache $cache,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
        private ContentPublicConfiguration $content,
    ) {}

    /** @return array<string, array{links: list<array<string,mixed>>, sections: list<array<string,mixed>>}> */
    public function menus(bool $authenticated, ?string $locale = null): array
    {
        $locale ??= $this->activeLocale();
        $downloadsVisible = app(DownloadsPage::class)->isVisible();

        return $this->cache->remember(
            $locale,
            $authenticated,
            $downloadsVisible,
            fn (): array => $this->read($locale, $authenticated, $downloadsVisible),
        );
    }

    /** Return an empty label for a sidebar link without a section, or null when the page is absent. */
    public function sidebarSectionLabel(array $sidebar, string $url): ?string
    {
        $sections = [...($sidebar['sections'] ?? []), ['label' => '', 'links' => $sidebar['links'] ?? []]];
        foreach ($sections as $section) {
            foreach ($section['links'] as $link) {
                if ($link['url'] === $url || in_array($url, array_column($link['children'], 'url'), true)) {
                    return $section['label'];
                }
            }
        }

        return null;
    }

    /** @return array<string, array{links: list<array<string,mixed>>, sections: list<array<string,mixed>>}> */
    private function read(string $locale, bool $authenticated, bool $downloadsVisible): array
    {
        $menus = [];
        $navigationMenus = NavigationMenu::query()
            ->with([
                'sections' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
                'items' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
                'items.translations',
                'items.page' => fn ($query) => $query->effectivelyPublished(),
                'items.page.translations',
            ])
            ->orderBy('id')
            ->get();

        foreach ($navigationMenus as $menu) {
            $visible = $menu->items->filter(
                fn (NavigationItem $item): bool => $this->visible($item, $authenticated, $downloadsVisible)
            );
            $roots = [];
            $children = $visible->whereNotNull('parent_id')->groupBy('parent_id');
            foreach ($visible->whereNull('parent_id') as $item) {
                $mapped = $this->map($item, $locale);
                if ($mapped === null) {
                    continue;
                }

                $mapped['children'] = ($children->get($item->id) ?? collect())
                    ->where('navigation_section_id', $item->navigation_section_id)
                    ->map(fn (NavigationItem $child): ?array => $this->map($child, $locale))
                    ->filter()
                    ->values()
                    ->all();
                $roots[$item->navigation_section_id ?? 0][] = $mapped;
            }

            $sections = $menu->sections->filter(fn (NavigationSection $section): bool => isset($roots[$section->id]))
                ->map(fn (NavigationSection $section): array => [
                    'label' => $section->labels[$locale] ?? $section->labels[$this->locales->fallback()]
                        ?? array_values($section->labels)[0] ?? '',
                    'links' => $roots[$section->id],
                ])->values()->all();
            $menus[$menu->key] = ['links' => $roots[0] ?? [], 'sections' => $sections];
        }

        return $menus;
    }

    private function visible(NavigationItem $item, bool $authenticated, bool $downloadsVisible): bool
    {
        if (! $item->is_active) {
            return false;
        }

        if ($item->audience === NavigationAudience::Guest && $authenticated) {
            return false;
        }

        if ($item->audience === NavigationAudience::Authenticated && ! $authenticated) {
            return false;
        }

        if (! $this->routeEnabled($item, $authenticated, $downloadsVisible)) {
            return false;
        }

        return $item->link_type !== NavigationLinkType::CmsPage || $item->page !== null;
    }

    /** Keep administrator-managed system links consistent with module visibility flags. */
    private function routeEnabled(NavigationItem $item, bool $authenticated, bool $downloadsVisible): bool
    {
        if ($item->link_type !== NavigationLinkType::SystemRoute) {
            return true;
        }

        return match ($item->route_name) {
            'downloads.index' => $downloadsVisible,
            'gallery.index' => (bool) config('gallery.enabled'),
            'changelog.index' => $this->content->isChangelogEnabled(),
            'houses.index' => (bool) config('game-houses.enabled'),
            'shop.index' => app(ShopCatalog::class)->isVisible($authenticated),
            'guilds.index' => (bool) config('game-guilds.enabled'),
            'guilds.wars' => (bool) config('game-guilds.enabled') && (bool) config('game-guilds.wars_enabled'),
            'account.dashboard', 'account.support.index' => $authenticated,
            'login.show', 'register.show' => ! $authenticated,
            default => true,
        };
    }

    /** @return array<string,mixed>|null */
    private function map(NavigationItem $item, string $locale): ?array
    {
        $label = $item->translations->firstWhere('locale', $locale)
            ?? $item->translations->firstWhere('locale', $this->locales->fallback())
            ?? $item->translations->first();
        if (! $label instanceof NavigationItemTranslation) {
            return null;
        }

        $url = match ($item->link_type) {
            NavigationLinkType::SystemRoute => in_array($item->route_name, config('navigation.system_routes', []), true)
                ? $this->urls->route((string) $item->route_name, locale: $locale)
                : null,
            NavigationLinkType::ExternalUrl => $item->external_url,
            NavigationLinkType::CmsPage => $this->pageUrl($item, $locale),
        };
        if (! is_string($url) || $url === '' || $this->isHiddenChangelogLink($item, $url, $locale)) {
            return null;
        }

        return [
            'label' => $label->label,
            'url' => $url,
            'external' => $item->link_type === NavigationLinkType::ExternalUrl,
            'new_tab' => $item->open_in_new_tab,
        ];
    }

    /** Hide manually configured links to local Changelog pages while public access is disabled. */
    private function isHiddenChangelogLink(NavigationItem $item, string $url, string $locale): bool
    {
        if ($item->link_type !== NavigationLinkType::ExternalUrl || $this->content->isChangelogEnabled()) {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || ! $this->content->isChangelogPath($path)) {
            return false;
        }

        $portalUrl = $this->urls->forRoute('changelog.index', [], $locale);
        $host = parse_url($url, PHP_URL_HOST);
        $portalHost = parse_url($portalUrl, PHP_URL_HOST);

        return is_string($host) && is_string($portalHost) && strcasecmp($host, $portalHost) === 0;
    }

    private function pageUrl(NavigationItem $item, string $locale): ?string
    {
        if ($item->page?->system_key === 'downloads') {
            return $this->urls->route('downloads.index', locale: $locale);
        }

        $translation = $item->page?->translations->firstWhere('locale', $locale)
            ?? $item->page?->translations->firstWhere('locale', $this->locales->fallback())
            ?? $item->page?->translations->first();

        return $translation instanceof ContentEntryTranslation ?
            $this->urls->route('pages.show', ['slug' => $translation->slug], $locale)
            : null;
    }

    private function activeLocale(): string
    {
        $locale = app()->getLocale();

        return $this->locales->supports($locale) ? $locale : $this->locales->default();
    }
}
