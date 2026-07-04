<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminUsers\Pages;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Admin\ResendAdminActivation;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewAdminUser extends ViewRecord
{
    protected static string $resource = AdminUserResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->recordViewed();
    }

    /**
     * @return array<EditAction|Action>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('resendActivation')
                ->label('Resend activation email')
                ->visible(fn (): bool => $this->canResendActivation())
                ->action(function (): void {
                    $this->resendActivation();
                }),
            EditAction::make()
                ->visible(fn (): bool => AdminUserResource::canEdit($this->getRecord())),
        ];
    }

    /**
     * Resend an activation email for a pending admin user.
     */
    private function resendActivation(): void
    {
        $record = $this->getRecord();
        $actor = Filament::auth()->user();

        if (! $record instanceof AdminUser || ! $actor instanceof AdminUser) {
            return;
        }

        app(ResendAdminActivation::class)->resend($record, $actor);

        Notification::make()
            ->success()
            ->title('Activation email sent')
            ->send();
    }

    /**
     * Only pending admin identities can receive replacement activation emails.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function canResendActivation(): bool
    {
        $record = $this->getRecord();

        return $record instanceof AdminUser
            && $record->getRawOriginal('status') === AdminUserStatus::PendingActivation->value
            && AdminUserResource::canCreate();
    }

    /**
     * Record explicit detail-page views without logging list page browsing.
     */
    private function recordViewed(): void
    {
        $record = $this->getRecord();
        $actor = Filament::auth()->user();

        if (! $record instanceof AdminUser || ! $actor instanceof AdminUser) {
            return;
        }

        app(RecordAdminUserActivity::class)->recordForAdminUser(
            $actor,
            AdminUserActivityType::AdminUserViewed,
            $record,
        );
    }
}
