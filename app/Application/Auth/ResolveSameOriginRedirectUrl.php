<?php

declare(strict_types=1);

namespace App\Application\Auth;

/**
 * Convert a trusted same-origin redirect candidate into a root-relative URL.
 */
final readonly class ResolveSameOriginRedirectUrl
{
    public function resolve(mixed $candidate, string $trustedUrl): ?string
    {
        if (! $this->isBasicCandidate($candidate)) {
            return null;
        }

        $candidateParts = parse_url($candidate);
        $trustedParts = parse_url($trustedUrl);

        if (! is_array($candidateParts) || ! is_array($trustedParts)) {
            return null;
        }

        if (! $this->hasAllowedOrigin($candidate, $candidateParts, $trustedParts)) {
            return null;
        }

        return $this->localUrl($candidateParts);
    }

    private function isBasicCandidate(mixed $candidate): bool
    {
        return is_string($candidate)
            && $candidate !== ''
            && trim($candidate) === $candidate
            && ! str_starts_with($candidate, '//')
            && ! str_contains($candidate, '\\')
            && preg_match('/[\x00-\x1F\x7F]/', $candidate) !== 1;
    }

    /**
     * Accept root-relative URLs or absolute HTTP(S) URLs on the trusted origin.
     *
     * @param  array<string, int|string>  $candidateParts
     * @param  array<string, int|string>  $trustedParts
     */
    private function hasAllowedOrigin(string $url, array $candidateParts, array $trustedParts): bool
    {
        if (str_starts_with($url, '/')) {
            return $this->isRootRelative($candidateParts);
        }

        if (
            filter_var($url, FILTER_VALIDATE_URL) === false
            || isset($candidateParts['user'])
            || isset($candidateParts['pass'])
        ) {
            return false;
        }

        return $this->sameOrigin($candidateParts, $trustedParts);
    }

    /**
     * Exclude components that would turn a root-relative string into an authority-bearing URL.
     *
     * @param  array<string, int|string>  $parts
     */
    private function isRootRelative(array $parts): bool
    {
        return ! isset($parts['scheme'])
            && ! isset($parts['host'])
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['port']);
    }

    /**
     * Require the absolute destination to use the trusted scheme, host, and effective port.
     *
     * @param  array<string, int|string>  $left
     * @param  array<string, int|string>  $right
     */
    private function sameOrigin(array $left, array $right): bool
    {
        $leftScheme = strtolower((string) ($left['scheme'] ?? ''));
        $rightScheme = strtolower((string) ($right['scheme'] ?? ''));
        $leftHost = strtolower((string) ($left['host'] ?? ''));
        $rightHost = strtolower((string) ($right['host'] ?? ''));

        return in_array($leftScheme, ['http', 'https'], true)
            && $leftScheme === $rightScheme
            && $leftHost !== ''
            && $leftHost === $rightHost
            && $this->effectivePort($left, $leftScheme) === $this->effectivePort($right, $rightScheme);
    }

    /**
     * Resolve omitted standard ports so equivalent absolute origins compare equal.
     *
     * @param  array<string, int|string>  $parts
     */
    private function effectivePort(array $parts, string $scheme): int
    {
        if (isset($parts['port'])) {
            return (int) $parts['port'];
        }

        return $scheme === 'https' ? 443 : 80;
    }

    /**
     * Rebuild the accepted destination without forwarding its absolute origin.
     *
     * @param  array<string, int|string>  $parts
     */
    private function localUrl(array $parts): string
    {
        $url = rtrim((string) ($parts['path'] ?? '/'), '/') ?: '/';

        if (isset($parts['query']) && $parts['query'] !== '') {
            $url .= '?'.$parts['query'];
        }

        if (isset($parts['fragment']) && $parts['fragment'] !== '') {
            $url .= '#'.$parts['fragment'];
        }

        return $url;
    }
}
