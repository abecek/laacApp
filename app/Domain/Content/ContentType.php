<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum ContentType: string
{
    case News = 'news';
    case Changelog = 'changelog';
    case Page = 'page';
}
