<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum NavigationAudience: string
{
    case Everyone = 'everyone';
    case Guest = 'guest';
    case Authenticated = 'authenticated';
}
