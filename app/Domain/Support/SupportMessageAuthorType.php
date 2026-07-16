<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportMessageAuthorType: string
{
    case PublicUser = 'public_user';
    case Guest = 'guest';
    case ExternalSecurityReporter = 'external_security_reporter';
    case AdminUser = 'admin_user';
    case System = 'system';
}
