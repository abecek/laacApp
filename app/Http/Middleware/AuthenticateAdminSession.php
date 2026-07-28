<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\EndsOnlyTheCurrentGuardSession;
use Closure;
use Filament\Http\Middleware\AuthenticateSession;

/**
 * Admin panel session authentication that leaves a concurrent public login in the shared cookie intact.
 *
 * Extends Filament's variant so the panel keeps redirecting to the panel login URL rather than the public one.
 */
final class AuthenticateAdminSession extends AuthenticateSession
{
    use EndsOnlyTheCurrentGuardSession;

    /**
     * Select the admin guard before the parent reads the request user and guard-namespaced password hash.
     *
     * Filament's own authentication middleware switches the default guard later in the panel stack. Without this
     * explicit selection, the session middleware can accidentally validate and terminate the public `web` login.
     *
     * @param  mixed  $request
     */
    public function handle($request, Closure $next): mixed
    {
        $this->auth->shouldUse('admin');

        return parent::handle($request, $next);
    }
}
