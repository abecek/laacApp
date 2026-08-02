<?php

declare(strict_types=1);

namespace App\Application\Auth;

/**
 * Resolves the session keys that belong to one authentication guard.
 *
 * The public site and the admin panel share a single session cookie, so every authentication value written into it
 * must be addressable per guard. Keeping the naming here means code that ends a session and code that keeps one
 * alive can never disagree about which entries belong to whom.
 */
/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class GuardSessionKeys
{
    /**
     * Session-backed authentication guards that share the single application session cookie.
     *
     * @return list<string>
     */
    public function sessionGuards(): array
    {
        return ['web', 'admin'];
    }

    /**
     * Key holding the password hash `AuthenticateSession` compares on each request.
     */
    public function passwordHash(string $guardName): string
    {
        return 'password_hash_'.$guardName;
    }

    /**
     * Key holding the login generation compared against the identity's `auth_session_version` column.
     */
    public function sessionVersion(string $guardName): string
    {
        return match ($guardName) {
            'admin' => AuthSessionVersion::ADMIN_SESSION_KEY,
            default => AuthSessionVersion::PUBLIC_SESSION_KEY,
        };
    }

    /**
     * Every session key owned by one guard.
     *
     * @return list<string>
     */
    public function all(string $guardName): array
    {
        $keys = [
            $this->passwordHash($guardName),
            $this->sessionVersion($guardName),
        ];

        if ($guardName === 'web') {
            $keys[] = PendingPublicTwoFactorChallenge::sessionKey();
            $keys[] = PendingPublicTwoFactorEnrollment::sessionKey();
        }

        return $keys;
    }
}
