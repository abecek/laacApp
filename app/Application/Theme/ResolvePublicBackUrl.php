<?php

declare(strict_types=1);

namespace App\Application\Theme;

use App\Application\Content\ContentPublicConfiguration;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class ResolvePublicBackUrl
{
    public function __construct(
        private Router $router,
        private ContentPublicConfiguration $content,
        private PublicThemePreview $preview,
    ) {}

    /**
     * Resolve a local GET target without executing it; normal navigation rechecks authentication on arrival.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function resolve(Request $request, string $fallback): string
    {
        $referer = $request->headers->get('referer');
        if (! is_string($referer) || ! $this->sameOrigin($request, $referer)) {
            return $fallback;
        }
        $target = Request::create($referer, 'GET');
        if ($target->getPathInfo() === $request->getPathInfo()) {
            return $fallback;
        }
        try {
            $route = $this->router->getRoutes()->match($target);
        } catch (HttpException) {
            return $fallback;
        }

        if ($route->parameter(PublicThemePreview::PARAMETER) !== $this->preview->theme($request)) {
            return $fallback;
        }

        if ($this->content->isChangelogRoute($route->getName()) && ! $this->content->isChangelogEnabled()) {
            return $fallback;
        }

        return $this->allowedRoute($route, $request) ? $referer : $fallback;
    }

    /** Exclude admin/action endpoints and targets incompatible with the current public login state. */
    private function allowedRoute(Route $route, Request $request): bool
    {
        $name = (string) $route->getName();
        $middleware = $route->gatherMiddleware();

        return $name !== '' && ! str_starts_with($name, 'admin.') && ! str_starts_with($name, 'filament.')
            && ! str_contains($name, 'logout')
            && ! (in_array('auth', $middleware, true) && $request->user() === null)
            && ! (in_array('guest', $middleware, true) && $request->user() !== null);
    }

    /** Reject alternate schemes/ports and embedded credentials, not merely foreign host names. */
    private function sameOrigin(Request $request, string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return ($parts['scheme'] ?? null) === $request->getScheme()
            && ($parts['host'] ?? null) === $request->getHost()
            && ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80)) === $request->getPort();
    }
}
