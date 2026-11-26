<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Downloads\DownloadsPage;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use App\Models\Content\NavigationItem;
use App\Models\Content\NavigationItemTranslation;
use App\Models\Content\NavigationMenu;
use Illuminate\Contracts\Cache\Repository;

final readonly class PublicNavigationReader
{
    public function __construct(
        private Repository $cache,
        private NavigationCache $keys,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
    ) {}

    /** @return array<string,list<array<string,mixed>>> */
    public function menus(bool $authenticated): array
    {
        $locale = $this->activeLocale();
        $downloadsVisible = app(DownloadsPage::class)->isVisible();

        return $this->cache->remember(
            $this->keys->key($locale, $authenticated, $downloadsVisible),
            300,
            fn (): array => $this->read($locale, $authenticated, $downloadsVisible),
        );
    }

    /** @return array<string,list<array<string,mixed>>> */
    private function read(string $locale, bool $authenticated, bool $downloadsVisible): array
    {
        $menus = [];
        $navigationMenus = NavigationMenu::query()
            ->with(['items.translations', 'items.page.translations'])
            ->orderBy('id')
            ->get();

        foreach ($navigationMenus as $menu) {
            $visible = $menu->items->filter(
                fn (NavigationItem $item): bool => $this->visible($item, $authenticated, $downloadsVisible)
            );
            $roots = [];
            foreach ($visible->whereNull('parent_id')->sortBy('sort_order') as $item) {
                $mapped = $this->map($item, $locale);
                if ($mapped === null) {
                    continue;
                }

                $mapped['children'] = $visible
                    ->where('parent_id', $item->getKey())
                    ->sortBy('sort_order')
                    ->map(fn (NavigationItem $child): ?array => $this->map($child, $locale))
                    ->filter()
                    ->values()
                    ->all();
                $roots[] = $mapped;
            }

            $menus[$menu->key] = $roots;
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

        if (! $this->routeEnabled($item, $downloadsVisible)) {
            return false;
        }

        return $item->link_type !== NavigationLinkType::CmsPage
            || ContentEntry::query()->effectivelyPublished()->whereKey($item->content_entry_id)->exists();
    }

    /** Keep administrator-managed system links consistent with module visibility flags. */
    private function routeEnabled(NavigationItem $item, bool $downloadsVisible): bool
    {
        if ($item->link_type === NavigationLinkType::SystemRoute && $item->route_name === 'downloads.index') {
            return $downloadsVisible;
        }

        if ($item->link_type === NavigationLinkType::SystemRoute && $item->route_name === 'houses.index') {
            return (bool) config('game-houses.enabled');
        }
        if ($item->link_type !== NavigationLinkType::SystemRoute
            || ! str_starts_with($item->route_name ?? '', 'guilds.')) {
            return true;
        }

        return (bool) config('game-guilds.enabled')
            && ($item->route_name !== 'guilds.wars' || (bool) config('game-guilds.wars_enabled'));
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
            NavigationLinkType::SystemRoute => $this->urls->route((string) $item->route_name),
            NavigationLinkType::ExternalUrl => $item->external_url,
            NavigationLinkType::CmsPage => $this->pageUrl($item, $locale),
        };
        if (! is_string($url) || $url === '') {
            return null;
        }

        return [
            'label' => $label->label,
            'url' => $url,
            'external' => $item->link_type === NavigationLinkType::ExternalUrl,
            'new_tab' => $item->open_in_new_tab,
        ];
    }

    private function pageUrl(NavigationItem $item, string $locale): ?string
    {
        if ($item->page?->system_key === 'downloads') {
            return $this->urls->forRoute('downloads.index', [], $locale);
        }

        $translation = $item->page?->translations->firstWhere('locale', $locale)
            ?? $item->page?->translations->firstWhere('locale', $this->locales->fallback())
            ?? $item->page?->translations->first();

        return $translation instanceof ContentEntryTranslation ?
            $this->urls->forRoute('pages.show', ['slug' => $translation->slug], $locale)
            : null;
    }

    private function activeLocale(): string
    {
        $locale = app()->getLocale();

        return $this->locales->supports($locale) ? $locale : $this->locales->default();
    }
}
