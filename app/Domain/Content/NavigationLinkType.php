<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum NavigationLinkType: string
{
    case SystemRoute = 'system_route';
    case CmsPage = 'cms_page';
    case ExternalUrl = 'external_url';
}
