<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminUserActivationToken;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

class ActivateAdminUser
{
    /**
     * Activate pending admin users through one-time, hashed activation tokens.
     */
    public function __construct(
        private readonly CreateAdminActivationToken $activationTokens,
        private readonly DatabaseManager $databaseManager,
        private readonly AdminActivityLogger $adminLogger,
    ) {}

    /**
     * Verify the raw token from the URL and assign the planned admin role.
     *
     * @throws Throwable
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function activate(AdminUser $adminUser, string $rawToken): AdminUser
    {
        if ($adminUser->getRawOriginal('status') === AdminUserStatus::Active->value) {
            throw ValidationException::withMessages([
                'token' => 'This admin account has already been activated.',
            ]);
        }

        $token = $this->findToken($adminUser, $rawToken);

        if (now()->greaterThanOrEqualTo($token->expires_at)) {
            $this->adminLogger->adminActivationFailed($adminUser, 'expired_token');

            throw ValidationException::withMessages([
                'token' => 'This admin activation link has expired.',
            ]);
        }

        /** @var AdminUser $activatedAdmin */
        $activatedAdmin = $this->databaseManager->connection('app')->transaction(
            function () use ($adminUser, $token): AdminUser {
                $token->forceFill(['used_at' => now()])->save();

                $adminUser->forceFill([
                    'status' => AdminUserStatus::Active,
                    'email_verified_at' => now(),
                ])->save();

                $adminUser->roles()->syncWithoutDetaching([$token->admin_role_id]);
                $this->revokeOtherTokens($adminUser, $token);

                return $adminUser->refresh();
            },
        );

        $this->adminLogger->adminActivated($activatedAdmin);

        return $activatedAdmin;
    }

    /**
     * Resolve the unused, unrevoked token matching the raw URL token for this admin.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function findToken(AdminUser $adminUser, string $rawToken): AdminUserActivationToken
    {
        /** @var AdminUserActivationToken|null $token */
        $token = AdminUserActivationToken::query()
            ->where('admin_user_id', $adminUser->getKey())
            ->where('token_hash', $this->activationTokens->hashToken($rawToken))
            ->first();

        if ($token === null) {
            $this->adminLogger->adminActivationFailed($adminUser, 'invalid_token');

            throw ValidationException::withMessages([
                'token' => 'This admin activation link is invalid.',
            ]);
        }

        if ($token->revoked_at !== null) {
            $this->adminLogger->adminActivationFailed($adminUser, 'revoked_token');

            throw ValidationException::withMessages([
                'token' => 'This admin activation link has been replaced. Please use the latest activation email.',
            ]);
        }

        if ($token->used_at !== null) {
            $this->adminLogger->adminActivationFailed($adminUser, 'used_token');

            throw ValidationException::withMessages([
                'token' => 'This admin activation link has already been used.',
            ]);
        }

        return $token;
    }

    /**
     * Revoke any other pending tokens once activation succeeds.
     */
    private function revokeOtherTokens(AdminUser $adminUser, AdminUserActivationToken $usedToken): void
    {
        AdminUserActivationToken::query()
            ->where('admin_user_id', $adminUser->getKey())
            ->whereKeyNot($usedToken->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }
}
