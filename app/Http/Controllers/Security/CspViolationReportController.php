<?php

declare(strict_types=1);

namespace App\Http\Controllers\Security;

use App\Application\Security\ContentSecurityPolicyConfiguration;
use App\Application\Security\CspViolationOperationsLogger;
use App\Application\Security\CspViolationReportParser;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receive anonymous browser CSP reports without persisting their original payloads.
 */
final readonly class CspViolationReportController
{
    public function __construct(
        private ContentSecurityPolicyConfiguration $configuration,
        private CspViolationReportParser $parser,
        private CspViolationOperationsLogger $logger,
    ) {}

    /**
     * Silently accept browser diagnostics after strict size and content-type checks.
     */
    public function __invoke(Request $request): Response
    {
        if (! $this->configuration->reportingEnabled()) {
            return response()->noContent(Response::HTTP_NOT_FOUND);
        }

        $contentType = strtolower(trim(explode(';', (string) $request->header('Content-Type'))[0]));

        if (! in_array($contentType, ['application/csp-report', 'application/reports+json', 'application/json'], true)) {
            return response()->noContent(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }

        $maximumBytes = $this->configuration->maximumReportRequestBytes();
        $declaredLength = filter_var($request->header('Content-Length'), FILTER_VALIDATE_INT);

        if ($declaredLength !== false && $declaredLength > $maximumBytes) {
            return response()->noContent(Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $payload = $request->getContent();

        if (strlen($payload) > $maximumBytes) {
            return response()->noContent(Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $this->logger->reported($this->parser->parse($payload));

        return response()->noContent();
    }
}
