<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum PublicPostType: string
{
    case News = 'news';
    case Changelog = 'changelog';
}
