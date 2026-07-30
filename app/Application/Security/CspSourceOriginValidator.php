<?php

declare(strict_types=1);

namespace App\Application\Security;

/**
 * Validate deployment CSP origins without accepting keywords, paths, credentials, or directive injection.
 */
final class CspSourceOriginValidator
{
    /**
     * Accept an exact network origin or an explicit wildcard subdomain origin.
     */
    public function isValid(string $source): bool
    {
        return $this->isWildcardOrigin($source) || $this->isExactOrigin($source);
    }

    /**
     * Validate an explicit wildcard subdomain origin and its optional port.
     */
    private function isWildcardOrigin(string $source): bool
    {
        if (preg_match(
            '#^(https?|wss?)://\*\.([A-Za-z0-9.-]+)(?::([0-9]{1,5}))?$#',
            $source,
            $wildcardParts,
        ) !== 1) {
            return false;
        }

        $port = isset($wildcardParts[3]) ? (int) $wildcardParts[3] : null;

        return $this->isValidHost($wildcardParts[2])
            && ($port === null || ($port >= 1 && $port <= 65_535));
    }

    /**
     * Reject every parsed URL component that would make an exact origin broader or ambiguous.
     */
    private function isExactOrigin(string $source): bool
    {
        $parts = parse_url($source);

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? null, ['http', 'https', 'ws', 'wss'], true)) {
            return false;
        }

        if (! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['query']) || isset($parts['fragment']) || (($parts['path'] ?? '') !== '')) {
            return false;
        }

        return $this->isValidHost(trim((string) $parts['host'], '[]'));
    }

    /**
     * Accept DNS names and explicit IP literals only.
     */
    private function isValidHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            || filter_var($host, FILTER_VALIDATE_IP) !== false;
    }
}
