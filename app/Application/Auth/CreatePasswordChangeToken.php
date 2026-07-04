<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Data\CreatedPasswordChangeToken;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Throwable;

class CreatePasswordChangeToken
{
    /**
     * Prepare one-time password change confirmation tokens without storing raw tokens.
     */
    public function __construct(
        private readonly PublicAuthConfiguration $authConfig,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * Revoke previous active change tokens and store the already-hashed future password.
     *
     * @throws Throwable
     */
    public function create(User $user, string $newPasswordHash): CreatedPasswordChangeToken
    {
        $rawToken = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes($this->authConfig->passwordChangeTokenTtlMinutes());

        /** @var UserPasswordChangeToken $token */
        $token = $this->databaseManager->connection('app')->transaction(
            function () use ($user, $rawToken, $newPasswordHash, $expiresAt): UserPasswordChangeToken {
                $this->revokeActiveTokens($user);

                return UserPasswordChangeToken::query()->create([
                    'user_id' => $user->getKey(),
                    'token_hash' => $this->hashToken($rawToken),
                    'new_password_hash' => $newPasswordHash,
                    'expires_at' => $expiresAt,
                    'used_at' => null,
                    'revoked_at' => null,
                ]);
            },
        );

        return new CreatedPasswordChangeToken($token, $rawToken, $expiresAt);
    }

    /**
     * Produce a deterministic lookup hash while keeping raw tokens out of storage and logs.
     */
    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /**
     * Mark only currently active password change tokens as revoked before issuing a replacement.
     */
    private function revokeActiveTokens(User $user): void
    {
        UserPasswordChangeToken::query()
            ->where('user_id', $user->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]);
    }
}
