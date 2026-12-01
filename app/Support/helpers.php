<?php

declare(strict_types=1);

use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Application\Theme\PublicThemePreview;
use App\Application\Theme\ResolveThemeView;
use Illuminate\Http\Request;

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

if (! function_exists('public_canonical_route')) {
    /** Generate a localized public URL without a preview prefix. */
    function public_canonical_route(string $name, mixed $parameters = [], ?string $locale = null): string
    {
        return app(PublicLocalizedUrlGenerator::class)->route($name, $parameters, $locale, withPreview: false);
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

if (! function_exists('public_route_base_name')) {
    /** Remove the routing groups from a public route name. */
    function public_route_base_name(?string $name): ?string
    {
        if ($name !== null && str_starts_with($name, PublicThemePreview::ROUTE_PREFIX)) {
            $name = substr($name, strlen(PublicThemePreview::ROUTE_PREFIX));
        }

        return $name !== null && str_starts_with($name, 'localized.') ? substr($name, strlen('localized.')) : $name;
    }
}

if (! function_exists('public_request_is')) {
    /** Match a public route independently of its theme and locale prefixes. */
    function public_request_is(Request $request, string ...$names): bool
    {
        return in_array(public_route_base_name($request->route()?->getName()), $names, true);
    }
}
