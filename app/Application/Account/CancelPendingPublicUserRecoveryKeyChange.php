<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Notifications\PublicRecoveryKeyChangeCancelledNotification;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class CancelPendingPublicUserRecoveryKeyChange
{
    public function __construct(
        private DatabaseManager $database,
        private AccountActivityLogger $accountLogger,
        private RecordAdminUserActivity $adminActivity,
    ) {}

    /**
     * Stop a delayed recovery-key change after admin/support review.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function cancel(AdminUser $actor, UserRecoveryKeyChangeRequest $changeRequest): UserRecoveryKeyChangeRequest
    {
        if ($changeRequest->getRawOriginal('status') !== RecoveryKeyChangeStatus::Pending->value) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'Only pending recovery key changes can be stopped.',
            ]);
        }

        /** @var UserRecoveryKeyChangeRequest $cancelledRequest */
        $cancelledRequest = $this->database->connection('app')->transaction(function () use (
            $actor,
            $changeRequest,
        ): UserRecoveryKeyChangeRequest {
            /** @var UserRecoveryKeyChangeRequest $lockedRequest */
            $lockedRequest = UserRecoveryKeyChangeRequest::query()
                ->whereKey($changeRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->getRawOriginal('status') !== RecoveryKeyChangeStatus::Pending->value) {
                throw ValidationException::withMessages([
                    'recoveryKey' => 'Only pending recovery key changes can be stopped.',
                ]);
            }

            $lockedRequest->forceFill([
                'status' => RecoveryKeyChangeStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by_admin_user_id' => $actor->getKey(),
            ])->save();

            return $lockedRequest->refresh();
        });

        /** @var User|null $user */
        $user = $cancelledRequest->user()->first();

        if ($user !== null) {
            $user->notify(new PublicRecoveryKeyChangeCancelledNotification($cancelledRequest));
            $this->accountLogger->recoveryKeyChangeCancelled($user, $cancelledRequest, $actor);
            $this->adminActivity->recordForPublicUser(
                $actor,
                AdminUserActivityType::PublicUserRecoveryKeyChangeCancelled,
                $user,
                [
                    'target_public_user_id' => $user->getKey(),
                    'recovery_key_change_request_id' => $cancelledRequest->getKey(),
                    'support_ticket_id' => $cancelledRequest->cancellation_support_ticket_id,
                ],
            );
        }

        return $cancelledRequest;
    }
}
