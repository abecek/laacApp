<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\PublicUserStatus;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PublicUserModerationGuard
{
    /**
     * Ensure admin moderation can only move public users into supported account states.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function assertCanChangeStatus(User $user, string $status): void
    {
        if ($status === PublicUserStatus::Banned->value || $user->status === PublicUserStatus::Banned
            || GameAccountBanOperation::query()->where('user_id', $user->id)->where('state', 'pending')->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Use the dedicated game ban actions; banned or pending accounts cannot change status here.',
            ]);
        }

        if (PublicUserStatus::tryFrom($status) === null) {
            throw ValidationException::withMessages([
                'status' => 'The selected public user status is invalid.',
            ]);
        }

        if ($user->getRawOriginal('status') === PublicUserStatus::Deleted->value) {
            throw ValidationException::withMessages([
                'status' => 'Deleted public users cannot be moderated from the admin panel.',
            ]);
        }
    }
}
