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

        return $this->baseKey($locale, $authenticated).":guilds-$guilds-$wars:houses-$houses:downloads-$downloads";
    }

    public function clear(): void
    {
        foreach ($this->locales->codes() as $locale) {
            foreach (['0-0', '0-1', '1-0', '1-1'] as $flags) {
                foreach (['0:downloads-0', '0:downloads-1', '1:downloads-0', '1:downloads-1'] as $modules) {
                    $suffix = ":guilds-$flags:houses-$modules";
                    $this->cache->forget($this->baseKey($locale, false).$suffix);
                    $this->cache->forget($this->baseKey($locale, true).$suffix);
                }
            }
        }
    }

    /** Module variants must all be invalidated when an administrator edits a shared menu. */
    private function baseKey(string $locale, bool $authenticated): string
    {
        return "public-navigation-v2:$locale:".($authenticated ? 'authenticated' : 'guest');
    }
}
