<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\ItemShop\ShopCatalog;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Theme\PublicThemePreview;
use Closure;
use Illuminate\Contracts\Cache\Repository;

final readonly class NavigationCache
{
    public function __construct(
        private Repository $cache,
        private PublicLocaleRegistry $locales,
        private ContentPublicConfiguration $content,
        private PublicThemePreview $preview,
    ) {}

    /**
     * Cache one menu set by language, audience and public module visibility.
     *
     * @template T of array
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function remember(string $locale, bool $authenticated, bool $downloadsVisible, Closure $read): array
    {
        if ($this->preview->theme() !== null) {
            return $read();
        }

        return $this->cache->remember($this->key($locale, $authenticated, $downloadsVisible), 300, $read);
    }

    public function clear(): void
    {
        $visibilityVariants = [
            'gallery-0:changelog-0',
            'gallery-0:changelog-1',
            'gallery-1:changelog-0',
            'gallery-1:changelog-1',
        ];

        foreach ($this->locales->codes() as $locale) {
            foreach (['0-0', '0-1', '1-0', '1-1'] as $flags) {
                foreach (['0:downloads-0', '0:downloads-1', '1:downloads-0', '1:downloads-1'] as $modules) {
                    $suffix = ":guilds-$flags:houses-$modules";
                    foreach ($visibilityVariants as $visibility) {
                        foreach (['0', '1'] as $shop) {
                            $key = "$visibility:shop-$shop";
                            $this->cache->forget($this->baseKey($locale, false, $key).$suffix);
                            $this->cache->forget($this->baseKey($locale, true, $key).$suffix);
                        }
                    }
                }
            }
        }
    }

    private function key(string $locale, bool $authenticated, bool $downloadsVisible): string
    {
        $guilds = (int) (bool) config('game-guilds.enabled');
        $wars = (int) (bool) config('game-guilds.wars_enabled');

        $houses = (int) (bool) config('game-houses.enabled');
        $downloads = (int) $downloadsVisible;

        $gallery = (int) (bool) config('gallery.enabled');
        $changelog = (int) $this->content->isChangelogEnabled();

        $modules = ":guilds-$guilds-$wars:houses-$houses:downloads-$downloads";

        $shop = (int) app(ShopCatalog::class)->isVisible($authenticated);

        return $this->baseKey($locale, $authenticated, "gallery-$gallery:changelog-$changelog:shop-$shop").$modules;
    }

    /** Module variants must all be invalidated when an administrator edits a shared menu. */
    private function baseKey(string $locale, bool $authenticated, string $visibility): string
    {
        return "public-navigation-v3:$locale:$visibility:".($authenticated ? 'authenticated' : 'guest');
    }
}
