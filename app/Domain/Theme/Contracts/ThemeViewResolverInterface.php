<?php

declare(strict_types=1);

namespace App\Domain\Theme\Contracts;

interface ThemeViewResolverInterface
{
    /** Return the validated identifier for the active public theme. */
    public function activeTheme(): string;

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

    /** Resolve a public paginator template with the same theme fallback as pages. */
    public function resolvePaginationView(string $paginationName, ?string $themeName = null): string;
}
