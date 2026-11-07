<?php

declare(strict_types=1);

namespace App\Domain\Theme\Contracts;

interface ThemeViewResolverInterface
{
    /**
     * Resolve a public page view for the active theme, falling back to the main theme when needed.
     */
    public function resolvePageView(string $pageName, ?string $themeName = null): string;

    /**
     * Resolve a layout view that wraps public pages and shared portal chrome.
     */
    public function resolveLayoutView(string $layoutName = 'app', ?string $themeName = null): string;

    /**
     * Resolve a reusable theme partial such as the header, sidebars, topbar, or footer.
     */
    public function resolvePartialView(string $partialName, ?string $themeName = null): string;
}
