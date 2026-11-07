<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsurePublicTwoFactorEnrolled
{
    public function __construct(private PublicTwoFactorConfiguration $configuration) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('web')->user();

        if ($user instanceof User && $user->status === PublicUserStatus::Banned
            && $request->routeIs('account.dashboard', 'localized.account.dashboard')) {
            return $next($request);
        }

        if (! $this->configuration->required()
            || ! $user instanceof User
            || $user->hasPublicTwoFactorAuthentication()
        ) {
            return $next($request);
        }

        if ($request->routeIs('account.two-factor.setup', 'localized.account.two-factor.setup')) {
            return $next($request);
        }

        return new RedirectResponse(public_route('account.two-factor.setup'));
    }
}
