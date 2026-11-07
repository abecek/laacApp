<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Consent\RequiredAgreementResolver;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRequiredAgreementsAccepted
{
    /**
     * Keep authenticated account pages behind the required agreement acceptance gate.
     */
    public function __construct(
        private readonly RequiredAgreementResolver $agreementResolver,
    ) {}

    /**
     * Redirect users to the agreement gate when a newer required agreement version is missing.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user?->status === PublicUserStatus::Banned
            && $request->routeIs('account.dashboard', 'localized.account.dashboard')) {
            return $next($request);
        }

        if ($user === null || $this->agreementResolver->hasMissingForUser($user) === false) {
            return $next($request);
        }

        return redirect()->to(public_route('account.agreements.index'));
    }
}
