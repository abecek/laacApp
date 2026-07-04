<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminPermissions\Pages;

use App\Filament\Resources\AdminPermissions\AdminPermissionResource;
use Filament\Resources\Pages\ListRecords;

class ListAdminPermissions extends ListRecords
{
    protected static string $resource = AdminPermissionResource::class;
}
