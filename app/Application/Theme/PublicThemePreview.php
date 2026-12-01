<?php

declare(strict_types=1);

namespace App\Application\Theme;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;

final readonly class PublicThemePreview
{
    public const string PARAMETER = 'previewTheme';

    public const string ROUTE_PREFIX = 'theme-preview.';

    public const string ROBOTS = 'noindex, follow';

    public function __construct(private Router $router, private UrlGenerator $urls) {}

    /** Read only the value validated by the preview middleware. */
    public function theme(?Request $request = null): ?string
    {
        $theme = ($request ?? $this->urls->getRequest())->attributes->get(self::PARAMETER);

        return is_string($theme) ? $theme : null;
    }

    /**
     * @param  array<int|string, mixed>  $parameters
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Mirrors the URL generator's absolute URL option.
     */
    public function url(string $route, array $parameters, bool $absolute = true): string
    {
        $theme = $this->theme();
        $alias = self::ROUTE_PREFIX.$route;
        if ($theme !== null && $this->router->has($alias)) {
            return $this->urls->route($alias, [self::PARAMETER => $theme, ...$parameters], $absolute);
        }

        return $this->urls->route($route, $parameters, $absolute);
    }
}
