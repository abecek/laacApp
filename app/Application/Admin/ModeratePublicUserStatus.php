<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Game\PublicUserGameAccessSynchronizer;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;

class ModeratePublicUserStatus
{
    public function __construct(
        private readonly PublicUserModerationGuard $guard,
        private readonly AdminPermissionChecker $permissionChecker,
        private readonly RecordAdminUserActivity $adminUserActivity,
        private readonly PublicUserGameAccessSynchronizer $gameAccess,
        private readonly SendPublicUserSuspendedNotice $suspensionNotice,
        private readonly DatabaseManager $database,
    ) {}

    /**
     * Change a public user's moderation status and record a sanitized admin activity event.
     *
     * @throws ValidationException
     */
    public function changeStatus(AdminUser $actor, User $user, string $status, ?string $reason = null): User
    {
        return $this->database->connection('app')->transaction(function () use ($actor, $user, $status, $reason): User {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            return $this->changeLockedStatus($actor, $user, $status, $reason);
        });
    }

    /** Apply moderation while the same target lock used by ban operations is held. */
    private function changeLockedStatus(AdminUser $actor, User $user, string $status, ?string $reason): User
    {
        $this->guard->assertCanChangeStatus($user, $status);
        $this->assertActorCanSetStatus($actor, $status);

        $fromStatus = $user->getRawOriginal('status');

        $attributes = ['status' => $status];

        if ($status === PublicUserStatus::PendingEmailVerification->value) {
            $attributes['email_verified_at'] = null;
        }

        $user->forceFill($attributes)->save();

        if ($fromStatus !== $user->getRawOriginal('status')) {
            if ($user->getRawOriginal('status') === PublicUserStatus::Suspended->value) {
                $this->gameAccess->suspend($user);
                $this->suspensionNotice->send($user);
            }

            $this->adminUserActivity->recordForPublicUser(
                $actor,
                AdminUserActivityType::PublicUserStatusChanged,
                $user,
                [
                    'from_status' => $fromStatus,
                    'to_status' => $user->getRawOriginal('status'),
                    'reason' => $reason,
                    'target_public_user_id' => $user->getKey(),
                ],
            );
        }

        return $user->refresh();
    }

    /**
     * Use a dedicated permission for suspension because it revokes app access and future game access.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function assertActorCanSetStatus(AdminUser $actor, string $status): void
    {
        $requiredPermission = $status === PublicUserStatus::Suspended->value
            ? AdminPermissionKey::PublicUsersStatusSuspend
            : AdminPermissionKey::PublicUsersModerate;

        if ($this->permissionChecker->can($actor, $requiredPermission)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => 'You do not have permission to set this public user status.',
        ]);
    }
}
