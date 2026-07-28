<?php

declare(strict_types=1);

namespace App\Application\Auth;

/**
 * Resolve an admin post-login destination without allowing cross-origin or path-confusion redirects.
 */
final readonly class ResolveSafeAdminIntendedUrl
{
    public function __construct(
        private ResolveSameOriginRedirectUrl $sameOriginRedirect,
    ) {}

    /**
     * Return a root-relative panel URL, or null when the intended destination is not safe.
     *
     * @param  list<string|null>  $blockedUrls
     */
    public function resolve(mixed $intendedUrl, ?string $panelUrl, array $blockedUrls): ?string
    {
        if ($panelUrl === null) {
            return null;
        }

        $localUrl = $this->sameOriginRedirect->resolve($intendedUrl, $panelUrl);

        if ($localUrl === null) {
            return null;
        }

        $intendedParts = parse_url($localUrl);
        $panelParts = parse_url($panelUrl);

        if (! is_array($intendedParts) || ! is_array($panelParts)) {
            return null;
        }

        $intendedPath = $this->normalizedPath($intendedParts);
        $panelPath = $this->normalizedPath($panelParts);

        if ($this->hasUnsafePathSyntax($intendedPath)) {
            return null;
        }

        if (! $this->isInsidePanel($intendedPath, $panelPath)) {
            return null;
        }

        if ($this->isBlocked($intendedPath, $blockedUrls)) {
            return null;
        }

        return $localUrl;
    }

    /**
     * Accept the configured panel root itself and anything nested below it.
     */
    private function isInsidePanel(string $intendedPath, string $panelPath): bool
    {
        return $intendedPath === $panelPath
            || str_starts_with($intendedPath, rtrim($panelPath, '/').'/');
    }

    /**
     * Reject path forms that browsers or proxies may normalize outside the validated panel prefix.
     */
    private function hasUnsafePathSyntax(string $path): bool
    {
        if (preg_match('/%(?:2e|2f|5c)/i', $path) === 1) {
            return true;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return true;
            }
        }

        return false;
    }

    /**
     * Reject panel entry URLs that would send the administrator straight back to the login screen.
     *
     * @param  list<string|null>  $blockedUrls
     */
    private function isBlocked(string $intendedPath, array $blockedUrls): bool
    {
        foreach ($blockedUrls as $blockedUrl) {
            if ($blockedUrl !== null && $intendedPath === $this->urlPath($blockedUrl)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return a canonical path from parsed URL components.
     *
     * @param  array<string, int|string>  $parts
     */
    private function normalizedPath(array $parts): string
    {
        return rtrim((string) ($parts['path'] ?? '/'), '/') ?: '/';
    }

    /**
     * Normalize absolute and relative URLs to their path for loop-target comparisons.
     */
    private function urlPath(string $url): string
    {
        $parts = parse_url($url);

        return is_array($parts) ? $this->normalizedPath($parts) : '/';
    }
}
