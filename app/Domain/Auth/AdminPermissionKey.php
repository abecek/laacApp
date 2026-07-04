<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum AdminPermissionKey: string
{
    case AdminAccess = 'admin.access';
    case AdminDashboardView = 'admin.dashboard.view';
}
