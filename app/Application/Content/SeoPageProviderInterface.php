<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\SeoPageData;

interface SeoPageProviderInterface
{
    /** @return iterable<SeoPageData> */
    public function indexablePages(): iterable;
}
