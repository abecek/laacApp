<?php

declare(strict_types=1);

namespace App\Application\Theme;

use App\Domain\Theme\Contracts\ThemeViewResolverInterface;
use InvalidArgumentException;

final readonly class ResolveThemeView
{
    public function __construct(
        private ThemeViewResolverInterface $themeViewResolver,
    ) {}

    public function activeTheme(): string
    {
        return $this->themeViewResolver->activeTheme();
    }

    /**
     * Resolve a theme-relative view name used by Blade includes and paginators.
     *
     * @throws InvalidArgumentException When the view group or name is invalid.
     */
    public function named(string $name): string
    {
        [$group, $view] = array_pad(explode('.', $name, 2), 2, '');

        return match ($group) {
            'pages' => $this->page($view),
            'layouts' => $this->layout($view),
            'partials' => $this->partial($view),
            'pagination' => $this->themeViewResolver->resolvePaginationView($view),
            default => throw new InvalidArgumentException('Unknown public theme view group.'),
        };
    }

    /**
     * Resolve the themed page that should replace the central content area.
     */
    public function page(string $pageName, ?string $themeName = null): string
    {
        return $this->themeViewResolver->resolvePageView($pageName, $themeName);
    }

    /**
     * Resolve the outer layout that owns shared public portal regions.
     */
    public function layout(string $layoutName = 'app', ?string $themeName = null): string
    {
        return $this->themeViewResolver->resolveLayoutView($layoutName, $themeName);
    }

    /**
     * Resolve a theme partial while preserving future theme fallback behavior.
     */
    public function partial(string $partialName, ?string $themeName = null): string
    {
        return $this->themeViewResolver->resolvePartialView($partialName, $themeName);
    }
}
