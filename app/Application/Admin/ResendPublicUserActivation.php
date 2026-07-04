<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Auth\SendPublicUserEmailVerification;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Throwable;

class ResendPublicUserActivation
{
    public function __construct(
        private readonly SendPublicUserEmailVerification $sendVerification,
        private readonly RecordAdminUserActivity $adminUserActivity,
    ) {}

    /**
     * Send a replacement activation email for a pending public user and record the admin action.
     *
     * @throws Throwable
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function resend(User $user, AdminUser $actor): void
    {
        if ($user->getRawOriginal('status') !== PublicUserStatus::PendingEmailVerification->value) {
            throw ValidationException::withMessages([
                'user' => 'Only pending public users can receive activation links.',
            ]);
        }

        $clearedVerifiedAt = $user->getAttribute('email_verified_at') !== null;

        if ($clearedVerifiedAt) {
            $user->forceFill(['email_verified_at' => null])->save();
        }

        $this->sendVerification->send($user);
        $this->adminUserActivity->recordForPublicUser(
            $actor,
            AdminUserActivityType::PublicUserActivationResent,
            $user,
            [
                'cleared_email_verified_at' => $clearedVerifiedAt,
                'target_public_user_id' => $user->getKey(),
            ],
        );
    }
}
