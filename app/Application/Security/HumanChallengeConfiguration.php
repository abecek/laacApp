<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\HumanChallengeProvider;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class HumanChallengeConfiguration
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    public function provider(): HumanChallengeProvider
    {
        $value = strtolower(trim((string) $this->config->get('human-challenge.provider', 'disabled')));

        return HumanChallengeProvider::tryFrom($value)
            ?? throw new InvalidArgumentException("Unsupported human challenge provider [{$value}].");
    }

    public function siteKey(): string
    {
        return trim((string) $this->config->get('human-challenge.turnstile.site_key', ''));
    }

    public function siteverifyUrl(): string
    {
        $url = trim((string) $this->config->get('human-challenge.turnstile.siteverify_url', ''));
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (filter_var($url, FILTER_VALIDATE_URL) === false || $scheme !== 'https' || ! is_string($host)) {
            throw new InvalidArgumentException('Turnstile Siteverify URL must be a valid HTTPS URL.');
        }

        return $url;
    }

    public function testingEnabled(): bool
    {
        $enabled = filter_var(
            $this->config->get('human-challenge.turnstile.testing_enabled', false),
            FILTER_VALIDATE_BOOL,
        );

        if (! $enabled) {
            return false;
        }

        $environment = strtolower(trim((string) $this->config->get('app.env', 'production')));

        if (! in_array($environment, ['local', 'testing'], true)) {
            throw new InvalidArgumentException('Turnstile testing mode is allowed only in local and testing environments.');
        }

        return true;
    }

    public function secretKey(): string
    {
        return trim((string) $this->config->get('human-challenge.turnstile.secret_key', ''));
    }

    /**
     * @return list<string>
     */
    public function allowedHostnames(): array
    {
        $hostnames = $this->config->get('human-challenge.turnstile.allowed_hostnames', []);

        if (! is_array($hostnames)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $hostname): string => strtolower(trim((string) $hostname)),
            $hostnames,
        ))));
    }

    public function connectTimeoutSeconds(): int
    {
        return $this->boundedInteger('human-challenge.turnstile.connect_timeout_seconds', 2, 1, 10);
    }

    public function timeoutSeconds(): int
    {
        return $this->boundedInteger('human-challenge.turnstile.timeout_seconds', 5, 1, 15);
    }

    /**
     * Fail early when Turnstile is selected without the values required for secure validation.
     */
    public function ensureTurnstileIsConfigured(): void
    {
        $this->siteverifyUrl();
        $this->testingEnabled();

        if ($this->siteKey() === '' || $this->secretKey() === '' || $this->allowedHostnames() === []) {
            throw new InvalidArgumentException(
                'Turnstile requires a site key, secret key, and at least one allowed hostname.',
            );
        }
    }

    private function boundedInteger(string $key, int $default, int $minimum, int $maximum): int
    {
        $value = filter_var($this->config->get($key, $default), FILTER_VALIDATE_INT);

        if ($value === false) {
            return $default;
        }

        return max($minimum, min($maximum, $value));
    }
}
