<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
        'recovery-key.email-change.report.show',
        'recovery-key.email-change.report.store',
        'account.email.confirm.show',
        'account.email.confirm',
        'account.email.security.show',
        'account.email.security.store',
        'support.thread.show',
        'support.thread.attachments.preview',
    ];

    /**
     * End authenticated public sessions as soon as account status no longer allows app access.
     */
    public function __construct(
        private readonly AuthFactory $authFactory,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->authFactory->guard('web');
        $user = $guard->user();

        if (! $user instanceof User || $this->canKeepPublicSession($user)) {
            return $next($request);
        }

        $guard->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($this->isSessionIndependentTokenRoute($request)) {
                return $next($request);
            }

            $request->session()->flash('error', $this->logoutMessage($user));
        }

        if ($this->isSessionIndependentTokenRoute($request)) {
            return $next($request);
        }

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

    private function logoutMessage(User $user): string
    {
        if ($user->getRawOriginal('status') === PublicUserStatus::Suspended->value) {
            return 'Your account is suspended. Please contact support if you believe this is a mistake.';
        }

        return 'Your account can no longer use authenticated account pages.';
    }
}
