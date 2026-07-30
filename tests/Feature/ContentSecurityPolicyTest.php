<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\AddContentSecurityPolicy;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    public function test_public_html_uses_report_only_policy_and_matching_asset_nonce(): void
    {
        $this->registerHtmlTestRoute();

        $response = $this->get('/csp-test');

        $response->assertOk();
        $response->assertHeader('Content-Security-Policy-Report-Only');
        $response->assertHeader(
            'Reporting-Endpoints',
            'csp-endpoint="https://laac.test/__laac/csp-report"',
        );

        $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');

        $this->assertMatchesRegularExpression("/'nonce-[A-Za-z0-9+\\/_-]+={0,2}'/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $nonceMatches);
        $this->assertNotEmpty($nonceMatches[1] ?? null);
        $response->assertSee('nonce="'.($nonceMatches[1] ?? '').'"', escape: false);
        $this->assertFalse($response->headers->has('Content-Security-Policy'));
    }

    public function test_each_html_response_receives_a_fresh_nonce(): void
    {
        $this->registerHtmlTestRoute();

        $firstPolicy = (string) $this->get('/csp-test')->headers->get(
            'Content-Security-Policy-Report-Only',
        );
        $secondPolicy = (string) $this->get('/csp-test')->headers->get(
            'Content-Security-Policy-Report-Only',
        );

        preg_match("/'nonce-([^']+)'/", $firstPolicy, $firstNonce);
        preg_match("/'nonce-([^']+)'/", $secondPolicy, $secondNonce);

        $this->assertNotSame($firstNonce[1] ?? null, $secondNonce[1] ?? null);
    }

    public function test_enforced_mode_replaces_the_report_only_header(): void
    {
        $this->registerHtmlTestRoute();
        config()->set('content-security-policy.mode', 'enforce');

        $response = $this->get('/csp-test');

        $response->assertOk();
        $response->assertHeader('Content-Security-Policy');
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_disabled_mode_emits_no_csp_or_reporting_headers(): void
    {
        $this->registerHtmlTestRoute();
        config()->set('content-security-policy.mode', 'disabled');

        $response = $this->get('/csp-test');

        $response->assertOk();
        $this->assertFalse($response->headers->has('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
        $this->assertFalse($response->headers->has('Reporting-Endpoints'));
    }

    public function test_non_html_responses_do_not_receive_document_policy(): void
    {
        $response = $this->get(route('robots'));

        $response->assertOk();
        $this->assertFalse($response->headers->has('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_filament_login_route_uses_the_csp_middleware(): void
    {
        $route = Route::getRoutes()->getByName('filament.admin.auth.login');

        $this->assertNotNull($route);
        $this->assertContains(AddContentSecurityPolicy::class, $route->gatherMiddleware());

        $response = $this->get(route('filament.admin.auth.login'));

        $response->assertOk();
        $response->assertHeader('Content-Security-Policy-Report-Only');
    }

    public function test_report_endpoint_accepts_legacy_reports_without_a_csrf_token(): void
    {
        $route = Route::getRoutes()->getByName('security.csp.report');

        $this->assertNotNull($route);
        $this->assertNotContains(EncryptCookies::class, $route->gatherMiddleware());
        $this->assertNotContains(StartSession::class, $route->gatherMiddleware());
        $this->assertNotContains(ValidateCsrfToken::class, $route->gatherMiddleware());

        $response = $this->call(
            'POST',
            route('security.csp.report', absolute: false),
            server: ['CONTENT_TYPE' => 'application/csp-report'],
            content: json_encode([
                'csp-report' => [
                    'effective-directive' => 'script-src-elem',
                    'blocked-uri' => 'inline',
                ],
            ], JSON_THROW_ON_ERROR),
        );

        $response->assertNoContent();
        $response->assertHeader('X-Correlation-Id');
        $this->assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_report_endpoint_rejects_unsupported_media_and_oversized_payloads(): void
    {
        $this->call(
            'POST',
            route('security.csp.report', absolute: false),
            server: ['CONTENT_TYPE' => 'text/plain'],
            content: '{}',
        )->assertStatus(415);

        config()->set('content-security-policy.reporting.max_request_bytes', 1_024);

        $this->call(
            'POST',
            route('security.csp.report', absolute: false),
            server: ['CONTENT_TYPE' => 'application/csp-report'],
            content: str_repeat('x', 1_025),
        )->assertStatus(413);
    }

    public function test_disabled_reporting_removes_headers_and_defensively_hides_a_cached_route(): void
    {
        config()->set('content-security-policy.reporting.enabled', false);
        $this->registerHtmlTestRoute();

        $htmlResponse = $this->get('/csp-test');

        $htmlResponse->assertOk();
        $this->assertFalse($htmlResponse->headers->has('Reporting-Endpoints'));
        $this->assertStringNotContainsString(
            'report-uri',
            (string) $htmlResponse->headers->get('Content-Security-Policy-Report-Only'),
        );
        $this->assertStringNotContainsString(
            'report-to',
            (string) $htmlResponse->headers->get('Content-Security-Policy-Report-Only'),
        );

        $this->call(
            'POST',
            '/__laac/csp-report',
            server: ['CONTENT_TYPE' => 'application/csp-report'],
            content: '{}',
        )->assertNotFound();
    }

    /**
     * Register a database-independent HTML surface that exposes the nonce used while rendering.
     */
    private function registerHtmlTestRoute(): void
    {
        Route::middleware('web')->get('/csp-test', static fn (): Response => response(
            '<script nonce="'.Vite::cspNonce().'"></script>',
            headers: ['Content-Type' => 'text/html; charset=UTF-8'],
        ));
    }
}
