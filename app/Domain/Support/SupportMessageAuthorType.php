<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportMessageAuthorType: string
{
    case PublicUser = 'public_user';
    case Guest = 'guest';
    case AdminUser = 'admin_user';
    case System = 'system';
}
