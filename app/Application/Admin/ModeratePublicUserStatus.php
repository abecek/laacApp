<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ModeratePublicUserStatus
{
    public function __construct(
        private readonly PublicUserModerationGuard $guard,
        private readonly RecordAdminUserActivity $adminUserActivity,
    ) {}

    /**
     * Change a public user's moderation status and record a sanitized admin activity event.
     *
     * @throws ValidationException
     */
    public function changeStatus(AdminUser $actor, User $user, string $status, ?string $reason = null): User
    {
        $this->guard->assertCanChangeStatus($user, $status);

        $fromStatus = $user->getRawOriginal('status');

        $attributes = ['status' => $status];

        if ($status === PublicUserStatus::PendingEmailVerification->value) {
            $attributes['email_verified_at'] = null;
        }

        $user->forceFill($attributes)->save();

        if ($fromStatus !== $user->getRawOriginal('status')) {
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
}
