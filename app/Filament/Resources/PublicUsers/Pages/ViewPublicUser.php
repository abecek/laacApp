<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\Pages;

use App\Application\Account\CancelPendingPublicUserRecoveryKeyChange;
use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\ModeratePublicUserStatus;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Admin\ResendPublicUserActivation;
use App\Application\Auth\ManagePublicTwoFactorAuthentication;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBridge\GameBridgeException;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Support\GameBanActions;
use App\Filament\Support\GameBridgeActionNotice;
use App\Models\AdminUser;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class ViewPublicUser extends ViewRecord
{
    protected static string $resource = PublicUserResource::class;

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
     * Add dedicated moderation actions without exposing generic identity or game-record editing.
     *
     * @return array<int, Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        $user = $this->getRecord();
        assert($user instanceof User);

        return [
            Action::make('resendActivation')
                ->label('Resend activation email')
                ->visible(fn (): bool => $this->canResendActivation())
                ->action(function (): void {
                    $this->resendActivation();
                }),
            Action::make('stopRecoveryKeyChange')
                ->label('Stop pending recovery key change')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->canStopPendingRecoveryKeyChange())
                ->action(function (): void {
                    $this->stopPendingRecoveryKeyChange();
                }),
            Action::make('resetTwoFactor')
                ->label('Reset public user 2FA')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Reset public user two-factor authentication?')
                ->modalDescription(
                    'This removes the authenticator and recovery codes, revokes sessions, and notifies the user.',
                )
                ->visible(fn (): bool => $this->canResetTwoFactor())
                ->action(function (): void {
                    $this->resetTwoFactor();
                }),
            Action::make('suspendPublicUser')
                ->label('Suspend public user')
                ->color('danger')
                ->requiresConfirmation()
                ->schema([
                    Textarea::make('reason')
                        ->label('Reason')
                        ->maxLength(500)
                        ->rows(3),
                ])
                ->visible(fn (): bool => $this->canSuspendPublicUser())
                ->action(function (array $data): void {
                    $this->suspendPublicUser($data);
                }),
            Action::make('releaseSecurityReportHold')->label('Release security report hold')->requiresConfirmation()
                ->modalDescription(fn () => app(CharacterAccessHolds::class)->securityReleaseRequiresBridge($user)
                    ? GameBridgeActionNotice::description()
                    : __('This hold applies only to the portal and can be released locally.'))
                ->visible(fn (): bool => app(CharacterAccessHolds::class)->getWebRestriction($user) === 'security_report'
                    && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersStatusSuspend))
                ->action(function () use ($user): void {
                    $admin = app(AdminPermissionChecker::class)->currentAdminUser();
                    abort_if($admin === null, 403);
                    try {
                        app(CharacterAccessHolds::class)->releaseSecurity($admin, $user);
                        Notification::make()->title('Security hold release requested.')->success()->send();
                    } catch (GameBridgeException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();
                    }
                }),
            ...GameBanActions::forUser($user),
            EditAction::make()
                ->visible(fn (): bool => PublicUserResource::canEdit($this->getRecord())),
        ];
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
     * Suspend this public user directly from the detail view without opening the edit form.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function suspendPublicUser(array $data): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof User);

        $this->record = app(ModeratePublicUserStatus::class)->changeStatus(
            $actor,
            $record,
            PublicUserStatus::Suspended->value,
            $this->publicUserSuspensionReason($data),
        );

        Notification::make()
            ->success()
            ->title('Public user suspended')
            ->send();
    }

    /**
     * Show the direct suspension CTA only when it can actually change the user state.
     */
    private function canSuspendPublicUser(): bool
    {
        $record = $this->getRecord();

        return $record instanceof User
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersStatusSuspend)
            && ! in_array($record->status, [PublicUserStatus::Suspended, PublicUserStatus::Banned], true);
    }

    /**
     * Keep direct user-view suspension audit context concise.
     *
     * @param  array<string, mixed>  $data
     */
    private function publicUserSuspensionReason(array $data): string
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        return $reason === ''
            ? 'Suspended from public user detail view.'
            : 'Suspended from public user detail view: '.$reason;
    }

    /**
     * Stop the newest pending recovery-key change for this public user after admin review.
     *
     * @throws Throwable
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function stopPendingRecoveryKeyChange(): void
    {
        $actor = Filament::auth()->user();
        $pendingChange = $this->pendingRecoveryKeyChange();

        assert($actor instanceof AdminUser);

        if ($pendingChange === null) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'There is no pending recovery key change to stop.',
            ]);
        }

        app(CancelPendingPublicUserRecoveryKeyChange::class)->cancel($actor, $pendingChange);

        Notification::make()
            ->success()
            ->title('Pending recovery key change stopped')
            ->send();
    }

    /**
     * Only admins with the dedicated recovery-key permission can stop delayed changes.
     */
    private function canStopPendingRecoveryKeyChange(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersRecoveryKeyChangesStop)
            && $this->pendingRecoveryKeyChange() !== null;
    }

    private function resetTwoFactor(): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        assert($actor instanceof AdminUser);
        assert($record instanceof User);

        app(ManagePublicTwoFactorAuthentication::class)->resetByAdmin($actor, $record);
        $this->record = $record->refresh();

        Notification::make()
            ->success()
            ->title('Public user 2FA reset')
            ->send();
    }

    private function canResetTwoFactor(): bool
    {
        $record = $this->getRecord();

        return app(PublicTwoFactorConfiguration::class)->enabled()
            && $record instanceof User
            && $record->hasPublicTwoFactorAuthentication()
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::PublicUsersTwoFactorReset);
    }

    /**
     * Resolve the newest pending recovery-key change for the current public-user record.
     */
    private function pendingRecoveryKeyChange(): ?UserRecoveryKeyChangeRequest
    {
        $record = $this->getRecord();

        if (! $record instanceof User) {
            return null;
        }

        /** @var UserRecoveryKeyChangeRequest|null $changeRequest */
        $changeRequest = $record->recoveryKeyChangeRequests()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->latest('requested_at')
            ->first();

        return $changeRequest;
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
