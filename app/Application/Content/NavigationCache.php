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
        return "public-navigation:$locale:".($authenticated ? 'authenticated' : 'guest');
    }

    public function clear(): void
    {
        foreach ($this->locales->codes() as $locale) {
            $this->cache->forget($this->key($locale, false));
            $this->cache->forget($this->key($locale, true));
        }
    }
}
