<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\EndGuardSession;
use App\Application\GameBan\ReadAccountGameBan;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Application\ItemShop\ShopPurchaseAccess;
use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Coordinates session limits across public features. */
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
     * End invalid sessions and isolate verified banned owners to a positive read-only route allowlist.
     */
    public function __construct(
        private readonly AuthFactory $authFactory,
        private readonly EndGuardSession $endGuardSession,
        private readonly ReadAccountGameBan $accountBan,
        private readonly CharacterAccessHolds $holds,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws QueryException If private ban ownership cannot be verified.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->authFactory->guard('web');
        $user = $guard->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $restriction = $this->holds->getWebRestriction($user);
        $response = $this->handleActiveSession($request, $next, $user, $restriction);
        if ($response !== null) {
            return $response;
        }

        if ($this->canInspectBan($request, $user)) {
            return $this->restrictedResponse($request, $next);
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

        $request->session()->flash('error', $this->logoutMessage($request, $user, $restriction));

        $locale = $request->route('locale');

        return new RedirectResponse(public_route('login.show', locale: is_string($locale) ? $locale : null));
    }

    /**
     * Return a response only when a valid session can stay authenticated.
     *
     * @param  Closure(Request): Response  $next
     */
    private function handleActiveSession(
        Request $request,
        Closure $next,
        User $user,
        ?string $restriction,
    ): ?Response {
        if (! $this->canKeepPublicSession($user) || ! $this->hasCurrentSessionVersion($request, $user)) {
            return null;
        }
        if ($restriction === null || $this->isNameRemediationRequest($request, $restriction)) {
            return $next($request);
        }
        if ($restriction === 'name_strike' && ! $this->isSessionIndependentTokenRoute($request)) {
            return new RedirectResponse(public_route('account.characters.rename.show'));
        }

        return null;
    }

    /** Permit the rename workflow and explicit logout during a restricted public session. */
    private function isNameRemediationRequest(Request $request, string $restriction): bool
    {
        return $restriction === 'name_strike' && public_request_is(
            $request,
            'account.characters.rename.show',
            'account.characters.rename.store',
            'logout',
        );
    }

    /**
     * Keep a fresh restricted login; never reuse the active session invalidated when the ban was imposed.
     *
     * @throws QueryException If the owner's local ban association cannot be read.
     */
    private function canInspectBan(Request $request, User $user): bool
    {
        return $user->email_verified_at !== null && $this->hasCurrentSessionVersion($request, $user)
            && ! $this->isSessionIndependentTokenRoute($request) && $this->accountBan->allowsRestrictedLogin($user);
    }

    /**
     * A positive allowlist also blocks crafted POSTs and Livewire updates from previously loaded account forms.
     *
     * @param  Closure(Request): Response  $next
     */
    private function restrictedResponse(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && public_request_is($request, 'account.dashboard')) {
            return $next($request);
        }
        if ($request->isMethod('POST') && public_request_is($request, 'logout', 'locale.switch')) {
            return $next($request);
        }

        return new RedirectResponse(public_route('account.dashboard'));
    }

    /**
     * Keep the bypass explicit so normal account and support routes still enforce account status.
     */
    private function isSessionIndependentTokenRoute(Request $request): bool
    {
        return public_request_is($request, ...self::SESSION_INDEPENDENT_TOKEN_ROUTES);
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

    private function logoutMessage(Request $request, User $user, ?string $restriction): string
    {
        $suspended = $user->getRawOriginal('status') === PublicUserStatus::Suspended->value;
        if ($suspended && public_request_is($request, 'shop.index', 'shop.points', 'shop.points.checkout')) {
            return ShopPurchaseAccess::SUSPENDED_MESSAGE;
        }

        if ($restriction !== null || $suspended) {
            return 'Your account is suspended. Please contact support if you believe this is a mistake.';
        }

        if (! $this->canKeepPublicSession($user)) {
            return 'Your account can no longer use authenticated account pages.';
        }

        return 'Your account identity changed. Log in again with your current email address.';
    }
}
