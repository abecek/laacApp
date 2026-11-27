<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Localization\PublicLocaleRegistry;
use Illuminate\Contracts\Cache\Repository;

final readonly class NavigationCache
{
    public function __construct(private Repository $cache, private PublicLocaleRegistry $locales) {}

    public function key(string $locale, bool $authenticated, bool $downloadsVisible): string
    {
        $guilds = (int) (bool) config('game-guilds.enabled');
        $wars = (int) (bool) config('game-guilds.wars_enabled');

        $houses = (int) (bool) config('game-houses.enabled');
        $downloads = (int) $downloadsVisible;

        $gallery = (int) (bool) config('gallery.enabled');

        $modules = ":guilds-$guilds-$wars:houses-$houses:downloads-$downloads";

        return $this->baseKey($locale, $authenticated, $gallery).$modules;
    }

    public function clear(): void
    {
        foreach ($this->locales->codes() as $locale) {
            foreach (['0-0', '0-1', '1-0', '1-1'] as $flags) {
                foreach (['0:downloads-0', '0:downloads-1', '1:downloads-0', '1:downloads-1'] as $modules) {
                    $suffix = ":guilds-$flags:houses-$modules";
                    foreach ([0, 1] as $gallery) {
                        $this->cache->forget($this->baseKey($locale, false, $gallery).$suffix);
                        $this->cache->forget($this->baseKey($locale, true, $gallery).$suffix);
                    }
                }
            }
        }
    }

    /** Module variants must all be invalidated when an administrator edits a shared menu. */
    private function baseKey(string $locale, bool $authenticated, int $gallery): string
    {
        return "public-navigation-v2:$locale:gallery-$gallery:".($authenticated ? 'authenticated' : 'guest');
    }
}
