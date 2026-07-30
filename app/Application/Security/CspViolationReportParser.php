<?php

declare(strict_types=1);

namespace App\Application\Security;

use JsonException;

/**
 * Normalize legacy CSP and Reporting API payloads without retaining sensitive URLs or samples.
 */
final class CspViolationReportParser
{
    private const int MAXIMUM_REPORTS_PER_REQUEST = 10;

    public function __construct(
        private readonly CspReportedOriginSanitizer $originSanitizer,
    ) {}

    /**
     * Decode supported browser report formats into a bounded log-safe representation.
     *
     * @return list<array<string, int|string|null>>
     */
    public function parse(string $payload): array
    {
        try {
            $decoded = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $reports = isset($decoded['csp-report'])
            ? [$decoded['csp-report']]
            : (array_is_list($decoded) ? $decoded : [$decoded]);
        $sanitizedReports = [];

        foreach (array_slice($reports, 0, self::MAXIMUM_REPORTS_PER_REQUEST) as $report) {
            $normalized = $this->normalizeReport($report);

            if ($normalized !== null) {
                $sanitizedReports[] = $normalized;
            }
        }

        return $sanitizedReports;
    }

    /**
     * Extract only fields needed to diagnose a policy, deliberately dropping full URLs and script samples.
     *
     * @return array<string, int|string|null>|null
     */
    private function normalizeReport(mixed $report): ?array
    {
        if (! is_array($report)) {
            return null;
        }

        $body = isset($report['body']) && is_array($report['body']) ? $report['body'] : $report;
        $effectiveDirective = $this->directive(
            $body['effective-directive'] ?? $body['effectiveDirective'] ?? null,
        );
        $violatedDirective = $this->directive(
            $body['violated-directive'] ?? $body['violatedDirective'] ?? null,
        );

        if ($effectiveDirective === null && $violatedDirective === null) {
            return null;
        }

        return [
            'effective_directive' => $effectiveDirective,
            'violated_directive' => $violatedDirective,
            'disposition' => $this->disposition($body['disposition'] ?? null),
            'blocked_location' => $this->safeLocation(
                $body['blocked-uri'] ?? $body['blockedURL'] ?? $body['blockedUrl'] ?? null,
            ),
            'document_origin' => $this->originSanitizer->sanitize(
                $body['document-uri'] ?? $body['documentURL'] ?? $report['url'] ?? null,
            ),
            'source_origin' => $this->originSanitizer->sanitize(
                $body['source-file'] ?? $body['sourceFile'] ?? null,
            ),
            'status_code' => $this->boundedInteger(
                $body['status-code'] ?? $body['statusCode'] ?? null,
                100,
                599,
            ),
            'line_number' => $this->boundedInteger(
                $body['line-number'] ?? $body['lineNumber'] ?? null,
                1,
                10_000_000,
            ),
            'column_number' => $this->boundedInteger(
                $body['column-number'] ?? $body['columnNumber'] ?? null,
                1,
                10_000_000,
            ),
        ];
    }

    /**
     * Keep only standardized directive names.
     */
    private function directive(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $directive = strtolower(trim(explode(' ', $value)[0]));

        return preg_match('/^[a-z][a-z0-9-]{0,63}$/', $directive) === 1 ? $directive : null;
    }

    /**
     * Distinguish report-only observations from enforced violations.
     */
    private function disposition(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $disposition = strtolower(trim($value));

        return in_array($disposition, ['report', 'enforce'], true) ? $disposition : null;
    }

    /**
     * Preserve CSP special blocked locations or reduce network URLs to an origin.
     */
    private function safeLocation(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $location = strtolower(trim($value));

        if (in_array($location, ['inline', 'eval', 'data', 'data:', 'blob', 'blob:', 'self'], true)) {
            return $location;
        }

        return $this->originSanitizer->sanitize($location) ?? 'other';
    }

    /**
     * Accept diagnostic integers only within realistic bounds.
     */
    private function boundedInteger(mixed $value, int $minimum, int $maximum): ?int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);

        if ($integer === false || $integer < $minimum || $integer > $maximum) {
            return null;
        }

        return $integer;
    }
}
