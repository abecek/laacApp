<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\Pages;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Admin\ResendPublicUserActivation;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\AdminUser;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Throwable;

class ViewPublicUser extends ViewRecord
{
    protected static string $resource = PublicUserResource::class;

    /**
     * Add moderation actions that do not mutate identity fields or game database state.
     *
     * @return array<int, Action|EditAction>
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
                ->visible(fn (): bool => PublicUserResource::canEdit($this->getRecord())),
        ];
    }

    /**
     * Record explicit detail views without logging public user list browsing.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->recordViewed();
    }

    /**
     * Send a replacement public activation email for pending users.
     *
     * @throws Throwable
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function resendActivation(): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof User);

        app(ResendPublicUserActivation::class)->resend($record, $actor);

        Notification::make()
            ->success()
            ->title('Activation email sent')
            ->send();
    }

    /**
     * Only pending public users can receive replacement activation emails from admins.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function canResendActivation(): bool
    {
        $record = $this->getRecord();

        return $record instanceof User
            && PublicUserResource::canEditStatus()
            && $record->getRawOriginal('status') === PublicUserStatus::PendingEmailVerification->value;
    }

    /**
     * Store a minimal actor/target audit row for public user detail inspection.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function recordViewed(): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        if (! $actor instanceof AdminUser || ! $record instanceof User) {
            return;
        }

        app(RecordAdminUserActivity::class)->recordForPublicUser(
            $actor,
            AdminUserActivityType::PublicUserViewed,
            $record,
            ['target_public_user_id' => $record->getKey()],
        );
    }
}
