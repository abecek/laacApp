<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;

/**
 * Keeps the session that performed a credential change signed in while every other session is revoked.
 *
 * Revoking other sessions relies on two markers going stale: the stored password hash compared by
 * `AuthenticateSession`, and the login generation compared against `auth_session_version`. Both markers live in the
 * session, so the acting session must refresh them or it would log itself out along with the others.
 */
final readonly class RetainCurrentGuardSession
{
    public function __construct(
        private AuthFactory $authFactory,
        private GuardSessionKeys $guardSessionKeys,
    ) {}

    /**
     * Refresh this session's authentication markers after the given identity changed its own credentials.
     *
     * Does nothing when there is no session or when the current login belongs to somebody else, so a credential
     * change performed from a guest or foreign session cannot keep that session alive.
     */
    public function afterCredentialChange(string $guardName, Authenticatable $user, Request $request): void
    {
        if (! $request->hasSession() || ! $this->isCurrentlyAuthenticatedAs($guardName, $user)) {
            return;
        }

        $session = $request->session();

        $this->refreshMarkers($guardName, $user, $session);
    }

    /**
     * Compare the acting identity with the session login so only the owner's session is preserved.
     */
    private function isCurrentlyAuthenticatedAs(string $guardName, Authenticatable $user): bool
    {
        $authenticated = $this->authFactory->guard($guardName)->user();

        return $authenticated !== null
            && (string) $authenticated->getAuthIdentifier() === (string) $user->getAuthIdentifier();
    }

    /**
     * Point the guard at the updated identity and record the new login generation.
     *
     * Replacing the guard's user matters more than it looks: `AuthenticateSession` rewrites the stored password hash
     * after the response, reading it from whatever instance the guard holds. Actions load their own model through
     * route binding, so without this the guard would still carry the pre-change password and would overwrite the
     * session with a stale value, logging this session out on the next request. The hash is also written directly,
     * which keeps the behaviour correct if that middleware is ever absent from the stack.
     */
    private function refreshMarkers(string $guardName, Authenticatable $user, Session $session): void
    {
        $this->authFactory->guard($guardName)->setUser($user);

        $session->put($this->guardSessionKeys->passwordHash($guardName), $user->getAuthPassword());

        $sessionVersion = $user->getAttribute('auth_session_version');

        if ($sessionVersion !== null) {
            $session->put($this->guardSessionKeys->sessionVersion($guardName), (int) $sessionVersion);
        }
    }
}
