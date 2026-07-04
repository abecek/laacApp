<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Auth\Data\CreatedEmailVerificationToken;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Throwable;

class CreateEmailVerificationToken
{
    /**
     * Prepare one-time verification tokens without ever persisting their raw value.
     */
    public function __construct(
        private readonly PublicAuthConfiguration $authConfig,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * Revoke previous active tokens and return a new raw token for immediate email delivery only.
     *
     * @throws Throwable
     */
    public function create(User $user): CreatedEmailVerificationToken
    {
        $rawToken = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes($this->authConfig->emailVerificationTokenTtlMinutes());

        /** @var UserEmailVerificationToken $token */
        $token = $this->databaseManager->connection('app')->transaction(function () use ($user, $rawToken, $expiresAt) {
            $this->revokeActiveTokens($user);

            return UserEmailVerificationToken::query()->create([
                'user_id' => $user->getKey(),
                'token_hash' => $this->hashToken($rawToken),
                'expires_at' => $expiresAt,
                'used_at' => null,
                'revoked_at' => null,
            ]);
        });

        return new CreatedEmailVerificationToken($token, $rawToken, $expiresAt);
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
    private function revokeActiveTokens(User $user): void
    {
        UserEmailVerificationToken::query()
            ->where('user_id', $user->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]);
    }
}
