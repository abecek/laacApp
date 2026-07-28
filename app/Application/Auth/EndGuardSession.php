<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;

/**
 * Ends one guard's login without destroying session state belonging to the other guard.
 *
 * The public site and the admin panel share a single session cookie on the same origin, so `Session::invalidate()`
 * would flush both identities at once. This service removes only the state owned by the named guard and then
 * rotates the session id, which preserves fixation protection while leaving a concurrent login intact.
 */
final readonly class EndGuardSession
{
    public function __construct(
        private AuthFactory $authFactory,
        private GuardSessionKeys $guardSessionKeys,
        private RotateSessionIdentity $sessionRotator,
    ) {}

    /**
     * Log the guard out, drop its namespaced session state, and rotate the session id and CSRF token.
     */
    public function end(string $guardName, Session $session): void
    {
        $guard = $this->authFactory->guard($guardName);

        if ($guard instanceof StatefulGuard) {
            $guard->logout();
        }

        $this->forgetGuardState($guardName, $session);
    }

    /**
     * Drop one guard's session state and rotate session security tokens without logging the guard out again.
     *
     * Used where the guard has already been logged out by framework code, so the only remaining task is keeping
     * the shared session bag free of that guard's leftovers.
     */
    public function forgetGuardState(string $guardName, Session $session): void
    {
        // The password hash must go too: `AuthenticateSession` compares it on the next request, so a stale entry
        // would immediately log out the next login made with a changed password.
        $session->forget($this->guardSessionKeys->all($guardName));

        $this->sessionRotator->afterIdentityChange($session, $guardName);
    }
}
