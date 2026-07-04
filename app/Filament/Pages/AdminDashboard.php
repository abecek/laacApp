<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;

class AdminDashboard extends Dashboard
{
    protected static string $routePath = '/dashboard';

    /**
     * Only admins with the initial dashboard permission may see the foundation dashboard.
     */
    public static function canAccess(): bool
    {
        $adminUser = Filament::auth()->user();

        return $adminUser instanceof AdminUser
            && $adminUser->hasAdminPermission(AdminPermissionKey::AdminDashboardView->value);
    }
}
