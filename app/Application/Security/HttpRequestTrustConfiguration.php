<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Validate deployment-owned proxy and host trust before Laravel applies forwarded request metadata.
 */
final readonly class HttpRequestTrustConfiguration
{
    public function __construct(
        private Repository $config,
    ) {}

    /**
     * Return explicit proxy IP addresses and CIDRs while rejecting unsafe wildcard trust.
     *
     * @return list<string>
     */
    public function trustedProxies(): array
    {
        $proxies = $this->commaSeparatedValues('http-security.trusted_proxies');

        foreach ($proxies as $proxy) {
            if (! $this->isIpAddressOrCidr($proxy)) {
                throw new InvalidArgumentException(
                    "Trusted proxy [{$proxy}] must be an explicit IP address or CIDR range.",
                );
            }
        }

        return $proxies;
    }

    /**
     * Resolve the forwarded-header convention used by the configured CDN or load balancer.
     */
    public function trustedProxyHeaders(): int
    {
        $headerSet = strtolower(trim((string) $this->config->get(
            'http-security.trusted_proxy_headers',
            'x-forwarded',
        )));

        return match ($headerSet) {
            'x-forwarded' => Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX,
            'forwarded' => Request::HEADER_FORWARDED,
            'aws-elb' => Request::HEADER_X_FORWARDED_AWS_ELB,
            default => throw new InvalidArgumentException(
                "Unsupported trusted proxy header set [{$headerSet}].",
            ),
        };
    }

    /**
     * Build Symfony host-validation patterns from APP_URL and optional exact deployment aliases.
     *
     * @return list<string>
     */
    public function trustedHostPatterns(): array
    {
        $appHost = parse_url((string) $this->config->get('app.url'), PHP_URL_HOST);

        if (! is_string($appHost) || $appHost === '') {
            throw new InvalidArgumentException('APP_URL must contain a host before trusted hosts can be configured.');
        }

        $hosts = [$this->normalizeHost($appHost), ...$this->commaSeparatedValues('http-security.trusted_hosts')];
        $hosts = array_values(array_unique(array_map($this->normalizeHost(...), $hosts)));
        $includeSubdomains = filter_var(
            $this->config->get('http-security.trusted_hosts_include_subdomains', false),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );

        if ($includeSubdomains === null) {
            throw new InvalidArgumentException('TRUSTED_HOSTS_INCLUDE_SUBDOMAINS must be true or false.');
        }

        return array_map(
            fn (string $host): string => $this->hostPattern($host, $includeSubdomains),
            $hosts,
        );
    }

    /**
     * Fail application bootstrap when deployment trust values would be ignored or interpreted unsafely.
     */
    public function ensureIsValid(): void
    {
        $this->trustedProxies();
        $this->trustedProxyHeaders();
        $this->trustedHostPatterns();
    }

    /**
     * Read a configuration value as a normalized list without accepting nested or non-scalar data.
     *
     * @return list<string>
     */
    private function commaSeparatedValues(string $key): array
    {
        $configured = $this->config->get($key, '');
        $values = is_array($configured) ? $configured : explode(',', (string) $configured);

        foreach ($values as $value) {
            if (! is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException("Configuration [{$key}] must be a comma-separated scalar list.");
            }
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $values,
        ))));
    }

    /**
     * Accept IPv4/IPv6 addresses and bounded CIDR prefixes only.
     */
    private function isIpAddressOrCidr(string $value): bool
    {
        if (! str_contains($value, '/')) {
            return filter_var($value, FILTER_VALIDATE_IP) !== false;
        }

        $parts = explode('/', $value);

        if (count($parts) !== 2 || ! ctype_digit($parts[1])) {
            return false;
        }

        [$address, $prefix] = $parts;
        $version = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 4 : 6;
        $maximumPrefix = $version === 4 ? 32 : 128;

        return filter_var($address, FILTER_VALIDATE_IP) !== false
            && (int) $prefix <= $maximumPrefix;
    }

    /**
     * Normalize and validate a host without accepting schemes, ports, paths, or wildcard expressions.
     */
    private function normalizeHost(string $host): string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        $host = trim($host, '[]');
        $isIpAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $isHostname = filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;

        if ($host === '' || (! $isIpAddress && ! $isHostname)) {
            throw new InvalidArgumentException(
                "Trusted host [{$host}] must be an exact hostname or IP address without a scheme or port.",
            );
        }

        return $host;
    }

    /**
     * Produce an anchored pattern and include subdomains only when the deployment opts in.
     */
    private function hostPattern(string $host, bool $includeSubdomains): string
    {
        $escapedHost = preg_quote($host, '/');

        return $includeSubdomains && filter_var($host, FILTER_VALIDATE_IP) === false
            ? '^(.+\.)?'.$escapedHost.'$'
            : '^'.$escapedHost.'$';
    }
}
