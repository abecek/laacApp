<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum AdminUserStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
    case Deleted = 'deleted';
}
