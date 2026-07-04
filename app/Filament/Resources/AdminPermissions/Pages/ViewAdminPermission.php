<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminPermissions\Pages;

use App\Filament\Resources\AdminPermissions\AdminPermissionResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAdminPermission extends ViewRecord
{
    protected static string $resource = AdminPermissionResource::class;
}
