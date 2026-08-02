<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\EndGuardSession;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicUserIsActive
{
    /**
     * Token-authorized public routes that must remain reachable without trusting a stale public session.
     *
     * @var list<string>
     */
    private const array SESSION_INDEPENDENT_TOKEN_ROUTES = [
        'recovery-key.change.report.show',
        'recovery-key.change.report.store',
        'account.email.confirm.show',
        'account.email.confirm',
        'account.email.security.show',
        'account.email.security.store',
        'support.thread.show',
        'support.thread.attachments.preview',
        'two-factor.recovery.cancel.show',
        'two-factor.recovery.cancel.store',
    ];

    /**
     * End authenticated public sessions as soon as account status no longer allows app access.
     */
    public function __construct(
        private readonly AuthFactory $authFactory,
        private readonly EndGuardSession $endGuardSession,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->authFactory->guard('web');
        $user = $guard->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $logoutMessage = $this->logoutMessage($user);

        if ($this->canKeepPublicSession($user) && $this->hasCurrentSessionVersion($request, $user)) {
            return $next($request);
        }

        if (! $request->hasSession()) {
            $guard->logout();

            return $this->isSessionIndependentTokenRoute($request)
                ? $next($request)
                : new RedirectResponse(public_route('login.show'));
        }

        $this->endGuardSession->end('web', $request->session());

        if ($this->isSessionIndependentTokenRoute($request)) {
            return $next($request);
        }

        $request->session()->flash('error', $logoutMessage);

        return new RedirectResponse(public_route('login.show'));
    }

    /**
     * Keep the bypass explicit so normal account and support routes still enforce account status.
     */
    private function isSessionIndependentTokenRoute(Request $request): bool
    {
        return $request->routeIs(...self::SESSION_INDEPENDENT_TOKEN_ROUTES);
    }

    private function canKeepPublicSession(User $user): bool
    {
        return $user->getRawOriginal('status') === PublicUserStatus::Active->value
            && $user->getRawOriginal('email_verified_at') !== null;
    }

    /**
     * Treat pre-versioning sessions as generation zero so a later identity change still expires them.
     */
    private function hasCurrentSessionVersion(Request $request, User $user): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        return (int) $request->session()->get(AuthSessionVersion::PUBLIC_SESSION_KEY, 0)
            === (int) $user->auth_session_version;
    }

    private function logoutMessage(User $user): string
    {
        if ($user->getRawOriginal('status') === PublicUserStatus::Suspended->value) {
            return 'Your account is suspended. Please contact support if you believe this is a mistake.';
        }

        if (! $this->canKeepPublicSession($user)) {
            return 'Your account can no longer use authenticated account pages.';
        }

        return 'Your account identity changed. Log in again with your current email address.';
    }
}
