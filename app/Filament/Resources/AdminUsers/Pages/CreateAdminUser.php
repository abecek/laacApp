<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminUsers\Pages;

use App\Application\Admin\InviteAdminUser;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateAdminUser extends CreateRecord
{
    protected static string $resource = AdminUserResource::class;

    /**
     * Create pending admin identities and email one-time activation links.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $roleKey = (string) $data['role_key'];

        unset($data['role_key'], $data['role_ids']);

        $actor = Filament::auth()->user();

        return app(InviteAdminUser::class)->invite(
            input: $data,
            roleKey: $roleKey,
            actor: $actor instanceof AdminUser ? $actor : null,
        );
    }
}
