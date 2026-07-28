<?php

declare(strict_types=1);

namespace App\Http\Middleware\Concerns;

use App\Application\Auth\EndGuardSession;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/**
 * Replaces the framework's whole-session flush in `AuthenticateSession` with guard-scoped cleanup.
 *
 * Laravel logs the user out and calls `Session::flush()` when the stored password hash no longer matches. On this
 * project the public site and the admin panel share one session cookie, so flushing would also drop the other
 * identity's login. Only the current guard's state is removed instead.
 */
trait EndsOnlyTheCurrentGuardSession
{
    /**
     * @param  Request  $request
     *
     * @throws AuthenticationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function logout($request): void
    {
        $guardName = (string) $this->auth->getDefaultDriver();

        $this->guard()->logoutCurrentDevice();

        app(EndGuardSession::class)->forgetGuardState($guardName, $request->session());

        throw new AuthenticationException('Unauthenticated.', [$guardName], $this->redirectTo($request));
    }
}
