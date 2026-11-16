<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Localization\PublicLocaleRegistry;
use Illuminate\Contracts\Cache\Repository;

final readonly class NavigationCache
{
    public function __construct(private Repository $cache, private PublicLocaleRegistry $locales) {}

    public function key(string $locale, bool $authenticated): string
    {
        $guilds = (int) (bool) config('game-guilds.enabled');
        $wars = (int) (bool) config('game-guilds.wars_enabled');

        $houses = (int) (bool) config('game-houses.enabled');

        return $this->baseKey($locale, $authenticated).":guilds-$guilds-$wars:houses-$houses";
    }

    public function clear(): void
    {
        foreach ($this->locales->codes() as $locale) {
            foreach (['0-0', '0-1', '1-0', '1-1'] as $flags) {
                foreach ([0, 1] as $houses) {
                    $this->cache->forget($this->baseKey($locale, false).':guilds-'.$flags.':houses-'.$houses);
                    $this->cache->forget($this->baseKey($locale, true).':guilds-'.$flags.':houses-'.$houses);
                }
            }
        }
    }

    /** Module variants must all be invalidated when an administrator edits a shared menu. */
    private function baseKey(string $locale, bool $authenticated): string
    {
        return "public-navigation:$locale:".($authenticated ? 'authenticated' : 'guest');
    }
}
