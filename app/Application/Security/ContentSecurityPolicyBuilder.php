<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Build one deterministic CSP from validated application and deployment origins.
 */
final readonly class ContentSecurityPolicyBuilder
{
    private const string TURNSTILE_ORIGIN = 'https://challenges.cloudflare.com';

    public function __construct(
        private ContentSecurityPolicyConfiguration $configuration,
        private Repository $config,
    ) {}

    /**
     * Build the policy for a request-specific nonce.
     */
    public function build(string $nonce): string
    {
        if (preg_match('/^[A-Za-z0-9+\\/_-]+={0,2}$/', $nonce) !== 1) {
            throw new InvalidArgumentException('The CSP nonce is not a valid base64 value.');
        }

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
            'script-src' => $this->sources('script-src', [
                "'self'",
                "'nonce-{$nonce}'",
                self::TURNSTILE_ORIGIN,
                ...$this->developmentScriptSources(),
            ]),
            'script-src-attr' => ["'none'"],
            'style-src' => $this->sources('style-src', [
                "'self'",
                "'nonce-{$nonce}'",
                ...$this->developmentStyleSources(),
            ]),
            // Filament and the public UI currently use bounded dynamic style attributes.
            'style-src-attr' => ["'unsafe-inline'"],
            'img-src' => $this->sources('img-src', ["'self'", 'data:', 'blob:']),
            'font-src' => $this->sources('font-src', ["'self'", 'data:']),
            'connect-src' => $this->sources('connect-src', [
                "'self'",
                self::TURNSTILE_ORIGIN,
                ...$this->developmentConnectionSources(),
            ]),
            'frame-src' => $this->sources('frame-src', [self::TURNSTILE_ORIGIN]),
            'media-src' => $this->sources('media-src', ["'self'", 'blob:']),
            'worker-src' => $this->sources('worker-src', ["'self'", 'blob:']),
            'manifest-src' => ["'self'"],
        ];

        if ($this->configuration->reportingEnabled()) {
            $directives['report-uri'] = [$this->configuration->reportEndpointPath()];
            $directives['report-to'] = ['csp-endpoint'];
        }

        if (! $this->configuration->developmentMode()) {
            $directives['upgrade-insecure-requests'] = [];
        }

        return implode('; ', array_map(
            static fn (string $directive, array $sources): string => trim(
                $directive.' '.implode(' ', $sources),
            ),
            array_keys($directives),
            array_values($directives),
        )).';';
    }

    /**
     * Build the same-origin Reporting API endpoint from APP_URL, never the inbound Host header.
     */
    public function reportingEndpointUrl(): string
    {
        $applicationUrl = rtrim((string) $this->config->get('app.url'), '/');

        if (filter_var($applicationUrl, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('APP_URL must be a valid absolute URL before CSP reporting is enabled.');
        }

        return $applicationUrl.$this->configuration->reportEndpointPath();
    }

    /**
     * Merge built-in sources with deployment-owned origins without duplicates.
     *
     * @param  list<string>  $builtInSources
     * @return list<string>
     */
    private function sources(string $directive, array $builtInSources): array
    {
        return array_values(array_unique([
            ...$builtInSources,
            ...$this->configuration->additionalSources($directive),
        ]));
    }

    /**
     * Allow the HTTPS Vite client only in development policies.
     *
     * @return list<string>
     */
    private function developmentScriptSources(): array
    {
        return $this->configuration->developmentMode() ? [$this->viteOrigin('https')] : [];
    }

    /**
     * Allow Vite-served styles only in development policies.
     *
     * @return list<string>
     */
    private function developmentStyleSources(): array
    {
        return $this->configuration->developmentMode() ? [$this->viteOrigin('https')] : [];
    }

    /**
     * Allow the Vite client and its secure HMR WebSocket only during development.
     *
     * @return list<string>
     */
    private function developmentConnectionSources(): array
    {
        if (! $this->configuration->developmentMode()) {
            return [];
        }

        return [
            $this->viteOrigin('https'),
            $this->viteOrigin('wss'),
        ];
    }

    /**
     * Derive the local Vite host from the already validated APP_URL host.
     */
    private function viteOrigin(string $scheme): string
    {
        $host = parse_url((string) $this->config->get('app.url'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            throw new InvalidArgumentException('APP_URL must contain a host before a development CSP can be built.');
        }

        $serializedHost = str_contains($host, ':') ? "[{$host}]" : $host;

        return sprintf('%s://%s:%d', $scheme, $serializedHost, $this->configuration->vitePort());
    }
}
