<?php

declare(strict_types=1);

namespace App\Domain\Support;

enum SupportTicketPublicAccessMode: string
{
    case AccountUser = 'account_user';
    case ExternalSecurityReporter = 'external_security_reporter';

    public function isVisibleToAccountUser(): bool
    {
        return $this === self::AccountUser;
    }
}
