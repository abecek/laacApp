<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminRoles\Pages;

use App\Filament\Resources\AdminRoles\AdminRoleResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAdminRole extends ViewRecord
{
    protected static string $resource = AdminRoleResource::class;

    /**
     * @return array<EditAction>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->visible(fn (): bool => AdminRoleResource::canEdit($this->getRecord())),
        ];
    }
}
