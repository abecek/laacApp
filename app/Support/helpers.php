<?php

declare(strict_types=1);

use App\Application\Localization\PublicLocalizedUrlGenerator;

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
