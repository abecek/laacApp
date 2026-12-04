<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\GameBan\ReadAccountGameBan;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\QueryException;

final readonly class PendingPublicTwoFactorChallenge
{
    private const string SESSION_KEY = 'auth.web.two_factor_challenge';

    public function __construct(
        private Session $session,
        private PublicTwoFactorConfiguration $configuration,
        private ReadAccountGameBan $accountBan,
        private CharacterAccessHolds $holds,
    ) {}

    public function begin(User $user, string $identifier): void
    {
        $this->session->put(self::SESSION_KEY, [
            'user_id' => (int) $user->getKey(),
            'auth_session_version' => (int) $user->auth_session_version,
            'identifier' => $identifier,
            'expires_at' => now()->addMinutes($this->configuration->challengeTtlMinutes())->getTimestamp(),
        ]);
    }

    /**
     * Recheck identity generation and eligibility, including an owned restricted ban session, before completing MFA.
     *
     * @throws QueryException If the current identity or its ban ownership cannot be read.
     */
    public function user(): ?User
    {
        $state = $this->state();

        if ($state === null || $state['expires_at'] < now()->getTimestamp()) {
            $this->forget();

            return null;
        }

        $user = User::query()->find($state['user_id']);

        if (! $user instanceof User || ! $this->isEligible($user)
            || $user->getRawOriginal('email_verified_at') === null
            || (int) $user->auth_session_version !== $state['auth_session_version']
            || ! $user->hasPublicTwoFactorAuthentication()
        ) {
            $this->forget();

            return null;
        }

        return $user;
    }

    /** Recheck holds established since the password step before completing MFA. */
    private function isEligible(User $user): bool
    {
        return $this->holds->getWebRestriction($user) !== 'security_report'
            && ($user->status === PublicUserStatus::Active || $this->accountBan->allowsRestrictedLogin($user));
    }

    public function identifier(): ?string
    {
        return $this->state()['identifier'] ?? null;
    }

    public function forget(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    public static function sessionKey(): string
    {
        return self::SESSION_KEY;
    }

    /**
     * @return array{user_id: int, auth_session_version: int, identifier: string, expires_at: int}|null
     */
    private function state(): ?array
    {
        $state = $this->session->get(self::SESSION_KEY);

        if (! is_array($state)
            || ! is_int($state['user_id'] ?? null)
            || ! is_int($state['auth_session_version'] ?? null)
            || ! is_string($state['identifier'] ?? null)
            || ! is_int($state['expires_at'] ?? null)
        ) {
            return null;
        }

        return $state;
    }
}
