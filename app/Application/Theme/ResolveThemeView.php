<?php

declare(strict_types=1);

namespace App\Application\Theme;

use App\Domain\Theme\Contracts\ThemeViewResolverInterface;

final readonly class ResolveThemeView
{
    public function __construct(
        private ThemeViewResolverInterface $themeViewResolver,
    ) {}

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
