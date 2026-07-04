<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Data\CreatedPasswordResetToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Throwable;

class CreatePasswordResetToken
{
    /**
     * Prepare one-time guest password reset tokens without storing raw tokens.
     */
    public function __construct(
        private readonly PublicAuthConfiguration $authConfig,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * Revoke previous active reset tokens and return a raw token for immediate email delivery only.
     *
     * @throws Throwable
     */
    public function create(User $user): CreatedPasswordResetToken
    {
        $rawToken = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes($this->authConfig->passwordResetTokenTtlMinutes());

        /** @var UserPasswordResetToken $token */
        $token = $this->databaseManager->connection('app')->transaction(
            function () use ($user, $rawToken, $expiresAt): UserPasswordResetToken {
                $this->revokeActiveTokens($user);

                return UserPasswordResetToken::query()->create([
                    'user_id' => $user->getKey(),
                    'token_hash' => $this->hashToken($rawToken),
                    'expires_at' => $expiresAt,
                    'used_at' => null,
                    'revoked_at' => null,
                ]);
            },
        );

        return new CreatedPasswordResetToken($token, $rawToken, $expiresAt);
    }

    /**
     * Produce a deterministic lookup hash while keeping raw tokens out of storage and logs.
     */
    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /**
     * Mark only currently active password reset tokens as revoked before issuing a replacement.
     */
    private function revokeActiveTokens(User $user): void
    {
        UserPasswordResetToken::query()
            ->where('user_id', $user->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]);
    }
}
