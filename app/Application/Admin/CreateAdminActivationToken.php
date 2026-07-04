<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Admin\Data\CreatedAdminActivationToken;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivationToken;
use Illuminate\Database\DatabaseManager;
use Throwable;

class CreateAdminActivationToken
{
    /**
     * Prepare one-time admin activation tokens without ever persisting their raw value.
     */
    public function __construct(
        private readonly AdminActivationConfiguration $activationConfig,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * Revoke previous active tokens and return a new raw token for immediate email delivery only.
     *
     * @throws Throwable
     */
    public function create(AdminUser $adminUser, AdminRole $adminRole): CreatedAdminActivationToken
    {
        $rawToken = bin2hex(random_bytes(32));
        $expiresAt = now()->addHours($this->activationConfig->tokenTtlHours());

        /** @var AdminUserActivationToken $token */
        $token = $this->databaseManager->connection('app')->transaction(function () use (
            $adminUser,
            $adminRole,
            $rawToken,
            $expiresAt,
        ): AdminUserActivationToken {
            $this->revokeActiveTokens($adminUser);

            return AdminUserActivationToken::query()->create([
                'admin_user_id' => $adminUser->getKey(),
                'admin_role_id' => $adminRole->getKey(),
                'token_hash' => $this->hashToken($rawToken),
                'expires_at' => $expiresAt,
                'used_at' => null,
                'revoked_at' => null,
            ]);
        });

        return new CreatedAdminActivationToken($token, $rawToken, $expiresAt);
    }

    /**
     * Produce a deterministic lookup hash while keeping raw tokens out of storage and logs.
     */
    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /**
     * Mark only currently active tokens as revoked when issuing a replacement token.
     */
    private function revokeActiveTokens(AdminUser $adminUser): void
    {
        AdminUserActivationToken::query()
            ->where('admin_user_id', $adminUser->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]);
    }
}
