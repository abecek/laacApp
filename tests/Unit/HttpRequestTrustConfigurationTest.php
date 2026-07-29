<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Security\HttpRequestTrustConfiguration;
use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Tests\TestCase;

class HttpRequestTrustConfigurationTest extends TestCase
{
    public function test_request_trust_defaults_to_no_proxies_and_the_exact_application_host(): void
    {
        $configuration = app(HttpRequestTrustConfiguration::class);

        $this->assertSame([], $configuration->trustedProxies());
        $this->assertSame(['^laac\\.test$'], $configuration->trustedHostPatterns());
        $this->assertSame(
            Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX,
            $configuration->trustedProxyHeaders(),
        );
    }

    public function test_request_trust_normalizes_explicit_proxy_ranges_and_host_aliases(): void
    {
        config()->set('http-security.trusted_proxies', ' 10.0.0.0/8, 2001:db8::/32,10.0.0.0/8 ');
        config()->set('http-security.trusted_hosts', 'WWW.EXAMPLE.COM, status.example.com.');
        config()->set('http-security.trusted_hosts_include_subdomains', true);

        $configuration = app(HttpRequestTrustConfiguration::class);

        $this->assertSame(['10.0.0.0/8', '2001:db8::/32'], $configuration->trustedProxies());
        $this->assertSame([
            '^(.+\\.)?laac\\.test$',
            '^(.+\\.)?www\\.example\\.com$',
            '^(.+\\.)?status\\.example\\.com$',
        ], $configuration->trustedHostPatterns());
    }

    public function test_request_trust_supports_documented_forwarded_header_conventions(): void
    {
        $configuration = app(HttpRequestTrustConfiguration::class);

        config()->set('http-security.trusted_proxy_headers', 'forwarded');
        $this->assertSame(Request::HEADER_FORWARDED, $configuration->trustedProxyHeaders());

        config()->set('http-security.trusted_proxy_headers', 'aws-elb');
        $this->assertSame(Request::HEADER_X_FORWARDED_AWS_ELB, $configuration->trustedProxyHeaders());
    }

    public function test_request_trust_rejects_wildcard_and_malformed_proxy_entries(): void
    {
        foreach (['*', 'REMOTE_ADDR', 'proxy.example.com', '10.0.0.0/99', '2001:db8::/129'] as $proxy) {
            config()->set('http-security.trusted_proxies', $proxy);

            try {
                app(HttpRequestTrustConfiguration::class)->trustedProxies();
                $this->fail("Proxy [{$proxy}] should have been rejected.");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('explicit IP address or CIDR', $exception->getMessage());
            }
        }
    }

    public function test_request_trust_rejects_invalid_hosts_and_header_conventions(): void
    {
        config()->set('http-security.trusted_hosts', 'https://example.com');

        $this->expectException(InvalidArgumentException::class);
        app(HttpRequestTrustConfiguration::class)->trustedHostPatterns();
    }

    public function test_request_trust_rejects_unknown_forwarded_header_convention(): void
    {
        config()->set('http-security.trusted_proxy_headers', 'cloudflare-magic');

        $this->expectException(InvalidArgumentException::class);
        app(HttpRequestTrustConfiguration::class)->trustedProxyHeaders();
    }

    public function test_request_trust_complete_validation_accepts_the_default_deployment_profile(): void
    {
        $configuration = app(HttpRequestTrustConfiguration::class);

        $configuration->ensureIsValid();

        $this->addToAssertionCount(1);
    }

    public function test_request_trust_rejects_invalid_subdomain_flag(): void
    {
        config()->set('http-security.trusted_hosts_include_subdomains', 'sometimes');

        $this->expectException(InvalidArgumentException::class);
        app(HttpRequestTrustConfiguration::class)->trustedHostPatterns();
    }

    public function test_trusted_host_patterns_reject_an_unconfigured_host(): void
    {
        Request::setTrustedHosts(app(HttpRequestTrustConfiguration::class)->trustedHostPatterns());

        try {
            $this->assertSame('laac.test', Request::create('https://laac.test')->getHost());

            $this->expectException(SuspiciousOperationException::class);
            Request::create('https://attacker.example')->getHost();
        } finally {
            Request::setTrustedHosts([]);
        }
    }

    public function test_http_kernel_uses_configured_proxy_and_host_middleware(): void
    {
        $middleware = app(Kernel::class)->getGlobalMiddleware();

        $this->assertContains(TrustHosts::class, $middleware);
        $this->assertContains(TrustConfiguredProxies::class, $middleware);
        $this->assertNotContains(TrustProxies::class, $middleware);
    }
}
