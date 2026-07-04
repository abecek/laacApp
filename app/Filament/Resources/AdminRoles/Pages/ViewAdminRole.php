<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminRoles\Pages;

use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\AdminRoles\AdminRoleResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;

class ViewAdminRole extends ViewRecord
{
    protected static string $resource = AdminRoleResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->recordViewed();
    }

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

    /**
     * Record explicit role detail-page views without logging list page browsing.
     */
    private function recordViewed(): void
    {
        $record = $this->getRecord();
        $actor = Filament::auth()->user();

        if (! $record instanceof AdminRole || ! $actor instanceof AdminUser) {
            return;
        }

        app(RecordAdminUserActivity::class)->record(
            $actor,
            AdminUserActivityType::RoleViewed,
            'admin_role',
            $record->getKey(),
            ['role_key' => $record->key],
        );
    }
}
