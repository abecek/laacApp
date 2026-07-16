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
            $request->session()->flash('error', $this->logoutMessage($user));
        }

        return new RedirectResponse(route('login.show'));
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
