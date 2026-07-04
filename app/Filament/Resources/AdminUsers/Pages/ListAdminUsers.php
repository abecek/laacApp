<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminUsers\Pages;

use App\Filament\Resources\AdminUsers\AdminUserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAdminUsers extends ListRecords
{
    protected static string $resource = AdminUserResource::class;

    /**
     * @return array<CreateAction>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->visible(fn (): bool => AdminUserResource::canCreate()),
        ];
    }
}
