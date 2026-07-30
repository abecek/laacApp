<?php

declare(strict_types=1);

namespace App\Application\Security;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Validate deployment-owned CSP settings before they can influence response headers.
 */
final readonly class ContentSecurityPolicyConfiguration
{
    /**
     * Directives that may receive additional deployment-specific origins.
     *
     * @var list<string>
     */
    private const array CONFIGURABLE_DIRECTIVES = [
        'script-src',
        'style-src',
        'img-src',
        'font-src',
        'connect-src',
        'frame-src',
        'media-src',
        'worker-src',
    ];

    public function __construct(
        private Repository $config,
        private CspSourceOriginValidator $originValidator,
    ) {}

    /**
     * Resolve whether CSP is disabled, observational, or enforced.
     */
    public function mode(): string
    {
        $mode = strtolower(trim((string) $this->config->get('content-security-policy.mode', 'report-only')));

        if (! in_array($mode, ['disabled', 'report-only', 'enforce'], true)) {
            throw new InvalidArgumentException(
                'CSP_MODE must be one of: disabled, report-only, enforce.',
            );
        }

        return $mode;
    }

    /**
     * Determine whether local Vite HTTPS and HMR origins belong in the policy.
     */
    public function developmentMode(): bool
    {
        return $this->boolean('content-security-policy.development', false);
    }

    /**
     * Return the validated Vite development port.
     */
    public function vitePort(): int
    {
        return $this->boundedInteger('content-security-policy.vite_port', 5173, 1, 65_535);
    }

    /**
     * Determine whether browsers should submit sanitized violation reports.
     */
    public function reportingEnabled(): bool
    {
        return $this->boolean('content-security-policy.reporting.enabled', true);
    }

    /**
     * Return the fixed same-origin report endpoint path.
     */
    public function reportEndpointPath(): string
    {
        $path = trim((string) $this->config->get(
            'content-security-policy.reporting.endpoint_path',
            '/__laac/csp-report',
        ));

        if (preg_match('#^/[A-Za-z0-9/_-]+$#', $path) !== 1) {
            throw new InvalidArgumentException('The CSP report endpoint must be an absolute path without a query.');
        }

        return $path;
    }

    /**
     * Limit report bodies before JSON decoding to prevent report-endpoint memory abuse.
     */
    public function maximumReportRequestBytes(): int
    {
        return $this->boundedInteger(
            'content-security-policy.reporting.max_request_bytes',
            16_384,
            1_024,
            65_536,
        );
    }

    /**
     * Bound anonymous browser reports per resolved client address.
     */
    public function reportRateLimitPerMinute(): int
    {
        return $this->boundedInteger(
            'content-security-policy.reporting.rate_limit_per_minute',
            60,
            1,
            1_000,
        );
    }

    /**
     * Return validated extra origins for one supported CSP directive.
     *
     * @return list<string>
     */
    public function additionalSources(string $directive): array
    {
        if (! in_array($directive, self::CONFIGURABLE_DIRECTIVES, true)) {
            throw new InvalidArgumentException("CSP directive [{$directive}] is not deployment-configurable.");
        }

        $configured = $this->config->get("content-security-policy.additional_sources.{$directive}", '');
        $values = is_array($configured) ? $configured : explode(',', (string) $configured);
        $sources = [];

        foreach ($values as $value) {
            if (! is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException("Additional CSP sources for [{$directive}] must be scalar.");
            }

            $source = rtrim(trim((string) $value), '/');

            if ($source === '') {
                continue;
            }

            if (! $this->originValidator->isValid($source)) {
                throw new InvalidArgumentException(
                    "Additional CSP source [{$source}] for [{$directive}] must be an absolute HTTP or WebSocket origin.",
                );
            }

            $sources[] = $source;
        }

        return array_values(array_unique($sources));
    }

    /**
     * Fail application bootstrap when any CSP setting is unsafe or would be ignored.
     */
    public function ensureIsValid(): void
    {
        $this->mode();
        $this->developmentMode();
        $this->vitePort();
        $this->reportingEnabled();
        $this->reportEndpointPath();
        $this->maximumReportRequestBytes();
        $this->reportRateLimitPerMinute();

        foreach (self::CONFIGURABLE_DIRECTIVES as $directive) {
            $this->additionalSources($directive);
        }
    }

    /**
     * Parse strict true/false settings without PHP's permissive truthiness.
     */
    private function boolean(string $key, bool $default): bool
    {
        $value = filter_var(
            $this->config->get($key, $default),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );

        if ($value === null) {
            throw new InvalidArgumentException("Configuration [{$key}] must be true or false.");
        }

        return $value;
    }

    /**
     * Parse a bounded integer without silently accepting malformed values.
     */
    private function boundedInteger(string $key, int $default, int $minimum, int $maximum): int
    {
        $configured = $this->config->get($key, $default);
        $value = filter_var($configured, FILTER_VALIDATE_INT);

        if ($value === false || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException(
                "Configuration [{$key}] must be an integer between {$minimum} and {$maximum}.",
            );
        }

        return $value;
    }
}
