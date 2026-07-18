<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum SeoPageSource: string
{
    case System = 'system';
    case Manual = 'manual';
}
