<?php

declare(strict_types=1);

namespace App\Application\Security;

/**
 * Reduce browser-reported URLs to a validated network origin before logging.
 */
final class CspReportedOriginSanitizer
{
    /**
     * Remove paths, query strings, fragments, credentials, and opaque browser values.
     */
    public function sanitize(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $parts = parse_url(trim($value));

        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https', 'ws', 'wss'], true)) {
            return null;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));

        if (! $this->isValidHost($host)) {
            return null;
        }

        $serializedHost = str_contains($host, ':') ? "[{$host}]" : $host;
        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';

        return "{$scheme}://{$serializedHost}{$port}";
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
