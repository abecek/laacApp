<?php

declare(strict_types=1);

namespace App\Infrastructure\Theme;

use App\Application\Theme\PublicThemePreview;
use App\Domain\Theme\Contracts\ThemeViewResolverInterface;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\View\Factory as ViewFactory;
use InvalidArgumentException;
use RuntimeException;

final readonly class BladeThemeViewResolver implements ThemeViewResolverInterface
{
    private const string DEFAULT_THEME = 'main';

    public function __construct(
        private ConfigRepository $config,
        private ViewFactory $viewFactory,
        private PublicThemePreview $preview,
    ) {}

    public function activeTheme(): string
    {
        return $this->resolvedThemeName(null);
    }

    /**
     * Resolve a public page view and protect callers from hardcoding theme paths.
     */
    public function resolvePageView(string $pageName, ?string $themeName = null): string
    {
        return $this->resolveView('pages', $pageName, $themeName);
    }

    /**
     * Resolve a layout view for the active theme so all page routes share the same chrome.
     */
    public function resolveLayoutView(string $layoutName = 'app', ?string $themeName = null): string
    {
        return $this->resolveView('layouts', $layoutName, $themeName);
    }

    /**
     * Resolve a partial view and keep fallback behavior consistent with pages and layouts.
     */
    public function resolvePartialView(string $partialName, ?string $themeName = null): string
    {
        return $this->resolveView('partials', $partialName, $themeName);
    }

    public function resolvePaginationView(string $paginationName, ?string $themeName = null): string
    {
        return $this->resolveView('pagination', $paginationName, $themeName);
    }

    /**
     * Resolve a themed view from the selected group and fall back to the configured base theme.
     */
    private function resolveView(string $viewGroup, string $viewName, ?string $themeName): string
    {
        $safeViewGroup = $this->validatedViewSegment($viewGroup, 'view group');
        $safeViewName = $this->validatedViewSegment($viewName, 'view name');
        $selectedThemeName = $this->resolvedThemeName($themeName);
        $selectedThemeView = $this->buildViewName($selectedThemeName, $safeViewGroup, $safeViewName);

        if ($this->viewFactory->exists($selectedThemeView)) {
            return $selectedThemeView;
        }

        $fallbackThemeName = $this->fallbackThemeName();
        $fallbackThemeView = $this->buildViewName($fallbackThemeName, $safeViewGroup, $safeViewName);

        if ($this->viewFactory->exists($fallbackThemeView)) {
            return $fallbackThemeView;
        }

        throw new RuntimeException(sprintf(
            'Unable to resolve theme view [%s] for theme [%s] or fallback theme [%s].',
            $safeViewName,
            $selectedThemeName,
            $fallbackThemeName,
        ));
    }

    /**
     * Fall back to the base theme when the requested theme is no longer installed.
     *
     * @throws InvalidArgumentException If a configured theme name is not a valid view segment.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function resolvedThemeName(?string $themeName): string
    {
        $configuredThemeName = $themeName ?: ($this->preview->theme() ?? $this->config->get('themes.public.active', self::DEFAULT_THEME));

        $name = $this->validatedViewSegment((string) $configuredThemeName, 'theme name');

        return is_dir(resource_path('views/themes/'.$name)) ? $name : $this->fallbackThemeName();
    }

    /**
     * Resolve the base theme used when a child theme does not provide a requested view.
     */
    private function fallbackThemeName(): string
    {
        $fallbackTheme = $this->config->get('themes.public.fallback', self::DEFAULT_THEME);

        return $this->validatedViewSegment((string) $fallbackTheme, 'fallback theme name');
    }

    /**
     * Validate theme and view segments before they are converted into Blade dot notation.
     */
    private function validatedViewSegment(string $viewSegment, string $label): string
    {
        $trimmedViewSegment = trim($viewSegment);

        if (
            $trimmedViewSegment === ''
            || str_contains($trimmedViewSegment, '..')
            || str_contains($trimmedViewSegment, '/')
            || str_contains($trimmedViewSegment, '\\')
            || preg_match('/^[A-Za-z0-9._-]+$/', $trimmedViewSegment) !== 1
        ) {
            throw new InvalidArgumentException(sprintf('Invalid %s [%s].', $label, $viewSegment));
        }

        return $trimmedViewSegment;
    }

    /**
     * Build the canonical Blade view name used by the resources/views/themes directory.
     */
    private function buildViewName(string $themeName, string $viewGroup, string $viewName): string
    {
        return sprintf('themes.%s.%s.%s', $themeName, $viewGroup, $viewName);
    }
}
