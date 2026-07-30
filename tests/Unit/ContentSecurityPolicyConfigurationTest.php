<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Security\ContentSecurityPolicyBuilder;
use App\Application\Security\ContentSecurityPolicyConfiguration;
use InvalidArgumentException;
use Tests\TestCase;

class ContentSecurityPolicyConfigurationTest extends TestCase
{
    public function test_default_policy_is_report_only_with_a_distinct_development_profile(): void
    {
        $configuration = app(ContentSecurityPolicyConfiguration::class);
        $policy = app(ContentSecurityPolicyBuilder::class)->build('dGVzdC1ub25jZQ==');

        $this->assertSame('report-only', $configuration->mode());
        $this->assertTrue($configuration->developmentMode());
        $this->assertTrue($configuration->reportingEnabled());
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("script-src 'self' 'nonce-dGVzdC1ub25jZQ=='", $policy);
        $this->assertStringContainsString('https://challenges.cloudflare.com', $policy);
        $this->assertStringContainsString('https://laac.test:5173', $policy);
        $this->assertStringContainsString('wss://laac.test:5173', $policy);
        $this->assertStringContainsString('report-uri /__laac/csp-report', $policy);
        $this->assertStringNotContainsString('upgrade-insecure-requests', $policy);
    }

    public function test_production_policy_excludes_vite_and_upgrades_insecure_requests(): void
    {
        config()->set('content-security-policy.development', false);

        $policy = app(ContentSecurityPolicyBuilder::class)->build('cHJvZHVjdGlvbi1ub25jZQ==');

        $this->assertStringNotContainsString('laac.test:5173', $policy);
        $this->assertStringContainsString('upgrade-insecure-requests;', $policy);
    }

    public function test_additional_sources_are_normalized_per_supported_directive(): void
    {
        config()->set(
            'content-security-policy.additional_sources.img-src',
            ' https://cdn.example.com/,https://*.images.example.com,https://cdn.example.com ',
        );

        $sources = app(ContentSecurityPolicyConfiguration::class)->additionalSources('img-src');

        $this->assertSame([
            'https://cdn.example.com',
            'https://*.images.example.com',
        ], $sources);
    }

    public function test_environment_sources_cannot_inject_keywords_directives_or_paths(): void
    {
        foreach ([
            "'unsafe-inline'",
            'https://cdn.example.com; script-src *',
            'https://user:password@cdn.example.com',
            'https://cdn.example.com/assets',
            'https://cdn.example.com:99999',
            'data:',
            '*',
        ] as $source) {
            config()->set('content-security-policy.additional_sources.script-src', $source);

            try {
                app(ContentSecurityPolicyConfiguration::class)->additionalSources('script-src');
                $this->fail("CSP source [{$source}] should have been rejected.");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('absolute HTTP or WebSocket origin', $exception->getMessage());
            }
        }
    }

    public function test_complete_validation_rejects_invalid_mode_boolean_limits_and_port(): void
    {
        $invalidSettings = [
            ['content-security-policy.mode', 'monitor'],
            ['content-security-policy.development', 'sometimes'],
            ['content-security-policy.reporting.enabled', 'sometimes'],
            ['content-security-policy.vite_port', 0],
            ['content-security-policy.reporting.max_request_bytes', 100],
            ['content-security-policy.reporting.rate_limit_per_minute', 0],
        ];

        foreach ($invalidSettings as [$key, $value]) {
            $original = config($key);
            config()->set($key, $value);

            try {
                app(ContentSecurityPolicyConfiguration::class)->ensureIsValid();
                $this->fail("CSP setting [{$key}] should have been rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            } finally {
                config()->set($key, $original);
            }
        }
    }

    public function test_policy_builder_rejects_an_invalid_nonce(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ContentSecurityPolicyBuilder::class)->build("invalid'; script-src *");
    }

    public function test_reporting_url_uses_app_url_instead_of_request_host_data(): void
    {
        config()->set('app.url', 'https://portal.example.com');

        $this->assertSame(
            'https://portal.example.com/__laac/csp-report',
            app(ContentSecurityPolicyBuilder::class)->reportingEndpointUrl(),
        );
    }
}
