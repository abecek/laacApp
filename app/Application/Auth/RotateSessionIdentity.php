<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Session\Session;

/**
 * Rotates the session id after a login or logout while keeping a concurrent identity usable.
 *
 * `Session::regenerate()` rotates the id and the CSRF token together. That is correct for a session holding one
 * identity, but the public site and the admin panel share a single session cookie here, so rotating the token would
 * invalidate every page the *other* identity has already rendered. The visible symptom is a "page expired" 419 on
 * the other side instead of it simply continuing to work.
 *
 * The session id is therefore always rotated, which is what protects against session fixation. The CSRF token is
 * rotated only when no other guard is left signed in, so there is no pre-authentication token left to protect.
 */
final readonly class RotateSessionIdentity
{
    public function __construct(
        private AuthFactory $authFactory,
        private GuardSessionKeys $guardSessionKeys,
    ) {}

    /**
     * Rotate the session after the given guard signed in or out.
     *
     * The changed guard is excluded from the "is anybody still signed in" check: on login it is trivially
     * authenticated, and on logout it has just been removed.
     */
    public function afterIdentityChange(Session $session, string $changedGuardName): void
    {
        $session->migrate(true);

        if ($this->isLastRemainingIdentity($changedGuardName)) {
            $session->regenerateToken();
        }
    }

    /**
     * Report whether no guard other than the changed one still holds a login in this session.
     */
    private function isLastRemainingIdentity(string $changedGuardName): bool
    {
        foreach ($this->guardSessionKeys->sessionGuards() as $guardName) {
            if ($guardName === $changedGuardName) {
                continue;
            }

            if ($this->authFactory->guard($guardName)->check()) {
                return false;
            }
        }

        return true;
    }
}
