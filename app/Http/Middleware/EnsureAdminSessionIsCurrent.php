<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\EndGuardSession;
use App\Models\AdminUser;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expires admin panel sessions whose generation no longer matches the stored admin identity.
 *
 * This is the admin counterpart of the public session generation check. It gives security-sensitive admin flows a
 * storage-agnostic way to revoke sessions on other devices without reaching into the session driver.
 */
class EnsureAdminSessionIsCurrent
{
    public function __construct(
        private readonly AuthFactory $authFactory,
        private readonly EndGuardSession $endGuardSession,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $this->authFactory->guard('admin')->user();

        if (! $admin instanceof AdminUser || $this->hasCurrentSessionVersion($request, $admin)) {
            return $next($request);
        }

        if ($request->hasSession()) {
            $this->endGuardSession->end('admin', $request->session());
        }

        return new RedirectResponse(filament()->getLoginUrl());
    }

    /**
     * Treat a session without a recorded generation as generation zero, so pre-upgrade sessions still expire on the
     * first deliberate revocation instead of being logged out immediately after deployment.
     */
    private function hasCurrentSessionVersion(Request $request, AdminUser $admin): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        return (int) $request->session()->get(AuthSessionVersion::ADMIN_SESSION_KEY, 0)
            === (int) $admin->auth_session_version;
    }
}
