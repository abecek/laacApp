<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Localization\PublicLocaleCookie;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizationViewData;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Livewire\LivewireManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class SetPublicLocale
{
    public function __construct(
        private Application $application,
        private Repository $config,
        private Factory $views,
        private PublicLocaleRegistry $locales,
        private PublicLocaleCookie $localeCookie,
        private PublicLocalizedUrlGenerator $localizedUrls,
        private PublicLocalizationViewData $viewData,
        private LivewireManager $livewire,
        private ContentPublicConfiguration $content,
    ) {}

    /**
     * Resolve URL locale, normalize canonical prefixes, and expose localized view navigation.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($this->isLivewireComponentUpdate($route)) {
            return $this->handleLivewireRequest($request, $next);
        }

        if (! $route instanceof Route) {
            return $next($request);
        }

        return $this->handlePublicRoute($request, $route, $next);
    }

    /**
     * Distinguish a Livewire component update from a full page load performed by Livewire navigation.
     *
     * `LivewireManager::isLivewireRequest()` only checks for the `X-Livewire` header, which Livewire also sends when
     * it fetches a whole document for `wire:navigate` or when following a redirect. Those responses render the public
     * layout and therefore still need the localized view data that the component-update path deliberately skips.
     */
    private function isLivewireComponentUpdate(?Route $route): bool
    {
        return $this->livewire->isLivewireRequest()
            && $route instanceof Route
            && $route->named('*livewire.update');
    }

    private function handlePublicRoute(Request $request, Route $route, Closure $next): Response
    {
        $routeLocale = $route->parameter('locale');
        $routeLocale = is_string($routeLocale) && $routeLocale !== '' ? $routeLocale : null;
        $activeLocale = $routeLocale ?? $this->locales->default();

        $this->application->setLocale($activeLocale);
        abort_if($this->content->isChangelogRoute($route->getName()) && ! $this->content->isChangelogEnabled(), 404);

        if ($routeLocale !== null && $this->locales->isDefault($routeLocale)) {
            $this->localeCookie->queue($routeLocale);

            return new RedirectResponse($this->localizedUrls->forRequest($request, $routeLocale), 301);
        }

        if ($routeLocale !== null) {
            $this->localeCookie->queue($routeLocale);
        } elseif ($this->shouldRedirectFromCookie($request, $route)) {
            $preferredLocale = $request->cookie($this->localeCookie->name());

            return new RedirectResponse(
                $this->localizedUrls->forRequest($request, (string) $preferredLocale),
                302,
            );
        }

        $publicLocalization = $this->viewData->forRequest($request, $activeLocale);
        $this->views->share('publicLocalization', $publicLocalization);
        $route->forgetParameter('locale');

        $response = $next($request);

        if ($publicLocalization['robots'] !== null) {
            $response->headers->set('X-Robots-Tag', (string) $publicLocalization['robots']);
        }

        return $response;
    }

    /**
     * Restore the persisted public preference only for updates whose original page used this middleware.
     */
    private function handleLivewireRequest(Request $request, Closure $next): Response
    {
        $preferredLocale = $request->cookie($this->localeCookie->name());
        $activeLocale = is_string($preferredLocale) && $this->locales->supports($preferredLocale)
            ? $preferredLocale
            : $this->locales->default();

        $this->application->setLocale($activeLocale);

        return $next($request);
    }

    private function shouldRedirectFromCookie(Request $request, Route $route): bool
    {
        if (! $request->isMethodSafe()) {
            return false;
        }

        $preferredLocale = $request->cookie($this->localeCookie->name());
        $automaticRoutes = $this->config->get('public-localization.automatic_redirect_routes', []);
        $routeName = $route->getName();
        $routeName = is_string($routeName) && str_starts_with($routeName, 'localized.')
            ? substr($routeName, strlen('localized.'))
            : $routeName;

        return is_string($preferredLocale)
            && $this->locales->supports($preferredLocale)
            && ! $this->locales->isDefault($preferredLocale)
            && is_array($automaticRoutes)
            && in_array($routeName, $automaticRoutes, true);
    }
}
