<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum AdminRoleKey: string
{
    case SuperAdmin = 'super_admin';
}
