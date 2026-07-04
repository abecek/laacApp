<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminPermissions\Pages;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminPermissions\AdminPermissionResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;

class ViewAdminPermission extends ViewRecord
{
    protected static string $resource = AdminPermissionResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->recordViewed();
    }

    /**
     * Record explicit permission detail-page views without logging list page browsing.
     */
    private function recordViewed(): void
    {
        $record = $this->getRecord();
        $actor = Filament::auth()->user();

        if (! $record instanceof AdminPermission || ! $actor instanceof AdminUser) {
            return;
        }

        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::PermissionViewed,
            'admin_permission',
            $record->getKey(),
            ['permission_keys' => [$record->key]],
        );
    }
}
