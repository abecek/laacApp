<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Theme\InstalledPublicThemes;
use App\Application\Theme\PublicThemePreview;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class SetPublicThemePreview
{
    public function __construct(
        private Repository $config,
        private InstalledPublicThemes $themes,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $theme = $route?->parameter(PublicThemePreview::PARAMETER);
        abort_unless(is_string($theme) && $this->config->get('themes.public.preview_enabled')
            && $this->themes->has($theme), 404);

        $route->forgetParameter(PublicThemePreview::PARAMETER);
        $request->attributes->set(PublicThemePreview::PARAMETER, $theme);
        // Livewire restores persistent middleware on a copy of the page request.
        request()->attributes->set(PublicThemePreview::PARAMETER, $theme);

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', PublicThemePreview::ROBOTS);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
