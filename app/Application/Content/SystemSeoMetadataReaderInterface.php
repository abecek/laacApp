<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\PublicSeoMetadataData;

interface SystemSeoMetadataReaderInterface
{
    public function forRoute(string $routeName, string $locale): PublicSeoMetadataData;
}
