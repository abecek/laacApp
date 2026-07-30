<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Security\ContentSecurityPolicyBuilder;
use App\Application\Security\ContentSecurityPolicyConfiguration;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attach a nonce-based CSP to HTML while leaving downloads and API payloads unchanged.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class AddContentSecurityPolicy
{
    public function __construct(
        private ContentSecurityPolicyConfiguration $configuration,
        private ContentSecurityPolicyBuilder $policyBuilder,
    ) {}

    /**
     * Generate the nonce before rendering so Vite and Livewire can reuse it in trusted tags.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->configuration->mode() === 'disabled') {
            return $next($request);
        }

        $nonce = base64_encode(random_bytes(24));
        Vite::useCspNonce($nonce);

        $response = $next($request);

        if (! $this->isHtmlResponse($response)) {
            return $response;
        }

        $headerName = $this->configuration->mode() === 'enforce'
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($headerName, $this->policyBuilder->build($nonce));

        if ($this->configuration->reportingEnabled()) {
            $reportUrl = $this->policyBuilder->reportingEndpointUrl();
            $response->headers->set('Reporting-Endpoints', sprintf('csp-endpoint="%s"', $reportUrl));
        }

        return $response;
    }

    /**
     * Apply document policy only where browsers interpret it.
     */
    private function isHtmlResponse(Response $response): bool
    {
        $contentType = strtolower((string) $response->headers->get('Content-Type'));

        return str_starts_with($contentType, 'text/html');
    }
}
