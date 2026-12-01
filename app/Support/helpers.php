<?php

declare(strict_types=1);

use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Application\Theme\ResolveThemeView;

if (! function_exists('public_route')) {
    /**
     * Generate a named public URL for the active public locale.
     */
    function public_route(
        string $name,
        mixed $parameters = [],
        ?string $locale = null,
    ): string {
        return app(PublicLocalizedUrlGenerator::class)->route($name, $parameters, $locale);
    }
}

if (! function_exists('public_route_path')) {
    /**
     * Generate a path-only named public URL for the active public locale.
     */
    function public_route_path(string $name, mixed $parameters = [], ?string $locale = null): string
    {
        return app(PublicLocalizedUrlGenerator::class)->path($name, $parameters, $locale);
    }
}

if (! function_exists('public_theme_view')) {
    /** Resolve a public view from the active theme and its configured fallback. */
    function public_theme_view(string $name): string
    {
        return app(ResolveThemeView::class)->named($name);
    }
}

if (! function_exists('public_current_link')) {
    /** Match a resolved public navigation URL to the current page. */
    function public_current_link(string $target): bool
    {
        return rtrim(url()->current(), '/') === rtrim($target, '/');
    }
}
