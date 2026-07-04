<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum AdminPermissionKey: string
{
    case AdminAccess = 'admin.access';
    case AdminDashboardView = 'admin.dashboard.view';
    case SystemStatusView = 'system.status.view';
    case AdminUsersView = 'admin.users.view';
    case AdminUsersCreate = 'admin.users.create';
    case AdminUsersUpdate = 'admin.users.update';
    case AdminUsersRolesUpdate = 'admin.users.roles.update';
}
