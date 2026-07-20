<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\SeoPageData;

final readonly class SeoPageCatalog
{
    /** @param list<SeoPageProviderInterface> $providers */
    public function __construct(
        private array $providers,
    ) {}

    /** @return iterable<SeoPageData> */
    public function indexablePages(): iterable
    {
        foreach ($this->providers as $provider) {
            foreach ($provider->indexablePages() as $page) {
                yield $page;
            }
        }
    }
}
