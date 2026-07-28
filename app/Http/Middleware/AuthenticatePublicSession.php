<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\EndsOnlyTheCurrentGuardSession;
use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Public `web` session authentication that leaves a concurrent admin login in the shared cookie intact.
 */
final class AuthenticatePublicSession extends AuthenticateSession
{
    use EndsOnlyTheCurrentGuardSession;

    /**
     * Select the public guard before the parent resolves the user and guard-namespaced password hash.
     *
     * @param  mixed  $request
     */
    public function handle($request, Closure $next): mixed
    {
        $this->auth->shouldUse('web');

        return parent::handle($request, $next);
    }
}
