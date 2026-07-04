<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminUsers\Pages;

use App\Application\Admin\AdminActivityLogger;
use App\Application\Admin\CreateAdminUser as CreateAdminUserAction;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAdminUser extends CreateRecord
{
    protected static string $resource = AdminUserResource::class;

    /**
     * Create admin identities through the application action used by CLI wrappers.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $roleKey = (string) $data['role_key'];

        unset($data['role_key'], $data['role_ids']);

        $adminUser = app(CreateAdminUserAction::class)->createWithRole($data, $roleKey);
        $actor = Filament::auth()->user();

        if ($actor instanceof AdminUser) {
            app(AdminActivityLogger::class)->adminUserCreated($actor, $adminUser);
        }

        return $adminUser;
    }
}
