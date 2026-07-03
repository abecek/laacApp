<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum PublicUserStatus: string
{
    case PendingEmailVerification = 'pending_email_verification';
    case Active = 'active';
    case Suspended = 'suspended';
    case Banned = 'banned';
    case Deleted = 'deleted';
}
